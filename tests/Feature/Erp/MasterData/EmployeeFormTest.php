<?php

namespace Tests\Feature\Erp\MasterData;

use App\Models\Employee;
use Tests\ErpTestCase;

/**
 * HRD keeps the employee data: adds and edits employees with their PT. Salary, ID numbers,
 * bank account and personal details are seen by HRD, CEO, superadmin and the employee only.
 */
class EmployeeFormTest extends ErpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\Department::firstOrCreate(['code' => 'GA'], ['name' => 'General Affair', 'status' => 'active']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso', 'project_id' => $this->project->id, 'department' => 'General Affair',
            'position' => 'Driver', 'employment_status' => 'contract', 'join_date' => '2026-11-01',
            'end_contract_date' => '2027-10-31', 'phone' => '0812000111',
            'id_card_number' => '3174000011112222', 'basic_salary' => 6500000, 'bank_name' => 'BCA', 'bank_account_number' => '1234567890',
        ], $extra);
    }

    public function test_hrd_adds_an_employee_with_the_pt_and_sensitive_data(): void
    {
        $hrd = $this->makeUser('hrd');

        $this->actingInProject($hrd)->get(route('erp.hr.employees.create'))->assertOk()
            ->assertSee('Data Pribadi')->assertSee('Gaji Pokok');

        $response = $this->post(route('erp.hr.employees.store'), $this->payload())->assertSessionHasNoErrors();

        $employee = Employee::where('name', 'Budi Santoso')->firstOrFail();
        $response->assertRedirect(route('erp.hr.employees.show', $employee));
        $this->assertSame($this->project->id, $employee->project_id);
        $this->assertNull($employee->user_id);
        $this->assertSame('active', $employee->status);
        $this->assertMatchesRegularExpression('/^EMP-\d{4}$/', $employee->nik);
        $this->assertSame('3174000011112222', $employee->id_card_number);
        $this->assertEquals(6500000, $employee->basic_salary);

        $this->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertSee('employee-private-data', false)->assertSee('3174000011112222')->assertSee('IDR 6.500.000');
    }

    public function test_hrd_cannot_set_the_company_email(): void
    {
        $this->actingInProject($this->makeUser('hrd'))
            ->post(route('erp.hr.employees.store'), $this->payload(['email' => 'palsu@mandau.id']))->assertSessionHasNoErrors();

        $this->assertNull(Employee::where('name', 'Budi Santoso')->value('email'));
    }

    public function test_department_and_position_are_required_and_the_department_must_be_on_the_list(): void
    {
        $this->actingInProject($this->makeUser('hrd'));

        $this->post(route('erp.hr.employees.store'), $this->payload(['department' => '', 'position' => '']))
            ->assertSessionHasErrors(['department', 'position']);
        $this->post(route('erp.hr.employees.store'), $this->payload(['department' => 'Divisi Ngarang']))
            ->assertSessionHasErrors('department');
        $this->assertSame(0, Employee::count());
    }

    public function test_head_of_hr_deletes_a_wrong_entry_but_not_someone_who_has_used_the_system(): void
    {
        $wrong = Employee::create($this->payload(['nik' => 'EMP-0601', 'name' => 'Salah Input']));
        $withAccount = Employee::create($this->payload(['nik' => 'EMP-0602', 'user_id' => $this->makeUser('staff')->id]));
        $withAdvance = Employee::create($this->payload(['nik' => 'EMP-0603', 'name' => 'Punya Advance']));
        \App\Models\Erp\EmployeeAdvance::create(['code' => 'ADVEXNPJ-09001', 'employee_id' => $withAdvance->id, 'status' => 'Draft', 'currency' => 'IDR', 'advance_amount' => 1000]);

        // HRD staff has no delete right
        $this->actingInProject($this->makeUser('hrd'))->delete(route('erp.hr.employees.destroy', $wrong))->assertForbidden();

        $this->actingInProject($this->makeUser('head_hr'));
        $this->get(route('erp.hr.employees.show', $wrong))->assertOk()->assertSee('Hapus');
        $this->delete(route('erp.hr.employees.destroy', $wrong))->assertRedirect(route('erp.hr.employees.index'));
        $this->assertNull(Employee::find($wrong->id));

        $this->delete(route('erp.hr.employees.destroy', $withAccount))->assertSessionHas('error', fn ($m) => str_contains($m, 'akun login'));
        $this->delete(route('erp.hr.employees.destroy', $withAdvance))->assertSessionHas('error', fn ($m) => str_contains($m, 'ADVEXNPJ'));
        $this->assertNotNull(Employee::find($withAccount->id));
        $this->assertNotNull(Employee::find($withAdvance->id));
    }

    public function test_the_next_nik_follows_the_series(): void
    {
        Employee::create(['name' => 'A', 'nik' => 'EMP-0041']);
        Employee::create(['name' => 'B', 'nik' => 'HR-2026-999']);

        $this->assertSame('EMP-0042', Employee::nextNik());
    }

    public function test_admin_edits_general_data_but_never_sees_or_changes_sensitive_data(): void
    {
        $employee = Employee::create($this->payload(['nik' => 'EMP-0500']));
        $admin = $this->makeUser('admin');

        $this->actingInProject($admin)->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertDontSee('employee-private-data', false)->assertDontSee('3174000011112222')->assertDontSee('1234567890');
        $this->get(route('erp.hr.employees.edit', $employee))->assertOk()
            ->assertDontSee('Gaji Pokok')->assertDontSee('3174000011112222');

        $this->put(route('erp.hr.employees.update', $employee), $this->payload([
            'nik' => 'EMP-0500', 'position' => 'Senior Driver', 'basic_salary' => 1, 'id_card_number' => 'HACKED',
        ]))->assertSessionHasNoErrors();

        $employee->refresh();
        $this->assertSame('Senior Driver', $employee->position);
        $this->assertEquals(6500000, $employee->basic_salary);
        $this->assertSame('3174000011112222', $employee->id_card_number);
    }

    public function test_ceo_superadmin_and_the_employee_themselves_see_sensitive_data(): void
    {
        $owner = $this->makeUser('staff');
        $employee = Employee::create($this->payload(['nik' => 'EMP-0501', 'user_id' => $owner->id]));

        foreach ([$this->makeUser('ceo'), $this->makeUser('superadmin'), $owner] as $viewer) {
            $this->actingInProject($viewer)->get(route('erp.hr.employees.show', $employee))->assertOk()
                ->assertSee('3174000011112222');
        }

        // the employee may look but not edit
        $this->actingInProject($owner)->get(route('erp.hr.employees.edit', $employee))->assertForbidden();
    }

    public function test_staff_without_employee_rights_cannot_add_or_edit(): void
    {
        $employee = Employee::create($this->payload(['nik' => 'EMP-0502']));
        $this->actingInProject($this->makeUser('staff'));

        $this->get(route('erp.hr.employees.create'))->assertForbidden();
        $this->post(route('erp.hr.employees.store'), $this->payload())->assertForbidden();
        $this->put(route('erp.hr.employees.update', $employee), $this->payload())->assertForbidden();
    }

    public function test_saving_the_login_account_keeps_the_data_hrd_filled_in(): void
    {
        $user = $this->makeUser('staff', [], ['name' => 'Budi Akun', 'email' => 'budi@mandau.id']);
        $employee = Employee::create($this->payload(['nik' => 'EMP-0503', 'user_id' => $user->id, 'email' => null]));

        $method = new \ReflectionMethod(\App\Http\Controllers\Erp\UserController::class, 'syncEmployeeProfile');
        $method->invoke(app(\App\Http\Controllers\Erp\UserController::class), $user, null);

        $employee->refresh();
        $this->assertSame('Budi Santoso', $employee->name);       // HRD's name kept
        $this->assertSame('Driver', $employee->position);
        $this->assertSame('2026-11-01', $employee->join_date->toDateString());
        $this->assertSame('EMP-0503', $employee->nik);
        $this->assertSame('budi@mandau.id', $employee->email);     // the company email follows the account
    }
}
