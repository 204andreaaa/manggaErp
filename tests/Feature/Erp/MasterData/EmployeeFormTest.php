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

    public function test_the_list_searches_and_filters_by_company_and_status(): void
    {
        $other = \App\Models\Project::create(['name' => 'Imprima', 'legal_name' => 'PT Intertel Media Prima', 'db_name' => 'mangga_test_unused_'.uniqid(), 'is_active' => true]);
        Employee::create($this->payload(['nik' => 'EMP-0701', 'name' => 'Andi Mandau']));
        Employee::create($this->payload(['nik' => 'EMP-0702', 'name' => 'Sari Imprima', 'project_id' => $other->id, 'position' => 'Teknisi']));
        Employee::create($this->payload(['nik' => 'EMP-0703', 'name' => 'Dodi Keluar', 'status' => 'resigned']));

        $this->actingInProject($this->makeUser('hrd'));
        $list = fn (array $query) => $this->get(route('erp.hr.employees.index', $query))->assertOk();

        // active only by default
        $list([])->assertSee('Andi Mandau')->assertSee('Sari Imprima')->assertDontSee('Dodi Keluar');
        $list(['status' => 'resigned'])->assertSee('Dodi Keluar')->assertDontSee('Andi Mandau');
        $list(['status' => 'all'])->assertSee('Dodi Keluar')->assertSee('Andi Mandau');
        $list(['project_id' => $other->id])->assertSee('Sari Imprima')->assertDontSee('Andi Mandau');
        $list(['q' => 'teknisi'])->assertSee('Sari Imprima')->assertDontSee('Andi Mandau');
        $list(['q' => 'EMP-0701'])->assertSee('Andi Mandau')->assertDontSee('Sari Imprima');
    }

    public function test_a_ktp_already_on_file_is_refused_and_names_its_holder(): void
    {
        Employee::create($this->payload(['nik' => 'EMP-0801', 'name' => 'Budi Lama', 'status' => 'resigned', 'id_card_number' => '3174 0000 1111 2222']));
        $this->actingInProject($this->makeUser('hrd'));

        $this->post(route('erp.hr.employees.store'), $this->payload(['name' => 'Budi Baru', 'id_card_number' => '3174.0000.1111.2222']))
            ->assertSessionHasErrors(['id_card_number' => 'No. KTP ini sudah dipakai Budi Lama (EMP-0801, Resign). Bila orangnya kembali bekerja, aktifkan kembali data lamanya.']);
        $this->assertSame(0, Employee::where('name', 'Budi Baru')->count());

        // saving the holder itself with its own KTP is fine
        $holder = Employee::where('name', 'Budi Lama')->first();
        $this->put(route('erp.hr.employees.update', $holder), $this->payload(['nik' => 'EMP-0801', 'name' => 'Budi Lama', 'id_card_number' => '3174000011112222']))
            ->assertSessionHasNoErrors();
    }

    public function test_hrd_uploads_and_removes_a_photo(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingInProject($this->makeUser('hrd'));

        $this->post(route('erp.hr.employees.store'), $this->payload([
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('budi.jpg', 120, 120),
        ]))->assertSessionHasNoErrors();
        $employee = Employee::where('name', 'Budi Santoso')->firstOrFail();
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($employee->photo_path);
        $this->get(route('erp.hr.employees.show', $employee))->assertOk()->assertSee($employee->photoUrl(), false);

        $path = $employee->photo_path;
        $this->put(route('erp.hr.employees.update', $employee), $this->payload(['nik' => $employee->nik, 'remove_photo' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->photo_path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($path);
    }

    public function test_documents_are_private_and_only_hrd_manages_them(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $owner = $this->makeUser('staff');
        $employee = Employee::create($this->payload(['nik' => 'EMP-0901', 'user_id' => $owner->id]));
        $hrd = $this->makeUser('hrd');

        $this->actingInProject($hrd)->post(route('erp.hr.employees.documents.store', $employee), [
            'type' => 'ktp', 'notes' => 'scan asli',
            'file' => \Illuminate\Http\UploadedFile::fake()->create('ktp-budi.pdf', 300, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $doc = \App\Models\EmployeeDocument::firstOrFail();
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($doc->file_path);
        $this->assertStringNotContainsString('public', $doc->file_path);

        $this->get(route('erp.hr.employees.show', $employee))->assertOk()->assertSee('ktp-budi.pdf')->assertSee('Unggah');
        $this->get(route('erp.hr.employees.documents.show', [$employee, $doc]))->assertOk();

        // the employee opens their own documents but cannot upload; admin and CEO-less roles do not see them
        $this->actingInProject($owner)->get(route('erp.hr.employees.documents.show', [$employee, $doc]))->assertOk();
        $this->post(route('erp.hr.employees.documents.store', $employee), ['type' => 'cv',
            'file' => \Illuminate\Http\UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->actingInProject($this->makeUser('admin'));
        $this->get(route('erp.hr.employees.documents.show', [$employee, $doc]))->assertForbidden();
        $this->get(route('erp.hr.employees.show', $employee))->assertOk()->assertDontSee('ktp-budi.pdf');
        $this->delete(route('erp.hr.employees.documents.destroy', [$employee, $doc]))->assertForbidden();

        // wrong type or a big file is refused
        $this->actingInProject($hrd)->post(route('erp.hr.employees.documents.store', $employee), [
            'type' => 'ktp', 'file' => \Illuminate\Http\UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf'),
        ])->assertSessionHasErrors('file');

        $this->delete(route('erp.hr.employees.documents.destroy', [$employee, $doc]))->assertRedirect();
        $this->assertSame(0, \App\Models\EmployeeDocument::count());
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($doc->file_path);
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
