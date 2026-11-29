<?php

namespace Tests\Feature\Erp\MasterData;

use App\Models\AccountRequest;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\ErpTestCase;

/**
 * HRD asks IT for an employee's login account and company email, either while adding the
 * employee or later from the employee page. IT makes the account or rejects the request.
 */
class AccountRequestTest extends ErpTestCase
{
    private User $hrd;
    private User $it;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hrd = $this->makeUser('hrd');
        $this->it = $this->makeUser('admin');
        $this->makeUser('general_affair'); // the role the GA department suggests
        $this->makeUser('superadmin');     // the role exists, only an admin may not give it
        \App\Models\Department::firstOrCreate(['code' => 'GA'], ['name' => 'General Affair', 'status' => 'active']);
    }

    private function employee(array $extra = []): Employee
    {
        return Employee::create(array_merge([
            'nik' => 'EMP-0900', 'name' => 'Budi Santoso', 'project_id' => $this->project->id,
            'department' => 'General Affair', 'position' => 'Driver', 'phone' => '0812999000', 'status' => 'active',
        ], $extra));
    }

    public function test_hrd_requests_the_account_while_adding_the_employee_and_it_is_notified(): void
    {
        $this->actingInProject($this->hrd)->post(route('erp.hr.employees.store'), [
            'name' => 'Budi Santoso', 'project_id' => $this->project->id, 'employment_status' => 'contract', 'department' => 'General Affair', 'position' => 'Driver',
            'request_account' => 1, 'account_notes' => 'butuh akses RF',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'dikirim ke IT'));

        $request = AccountRequest::firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertSame('butuh akses RF', $request->notes);
        $this->assertSame($this->hrd->id, $request->requested_by);
        $this->assertTrue(Notification::where('user_id', $this->it->id)->where('type', 'account_request')->exists());

        // no second request while one is waiting
        $this->post(route('erp.hr.employees.account-request', $request->employee))->assertSessionHas('error');
        $this->assertSame(1, AccountRequest::count());
    }

    public function test_adding_an_employee_without_the_tick_makes_no_request(): void
    {
        $this->actingInProject($this->hrd)->post(route('erp.hr.employees.store'), [
            'name' => 'Sopir Harian', 'project_id' => $this->project->id, 'employment_status' => 'freelance', 'department' => 'General Affair', 'position' => 'Driver',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, AccountRequest::count());
    }

    public function test_hrd_requests_later_from_the_employee_page(): void
    {
        $employee = $this->employee();

        $this->actingInProject($this->hrd)->get(route('erp.hr.employees.show', $employee))->assertOk()->assertSee('Ajukan Akun ke IT');
        $this->post(route('erp.hr.employees.account-request', $employee), ['notes' => 'mulai 1 Des'])->assertSessionHas('success');

        $this->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertSee('Menunggu dibuatkan IT')->assertSee('employee-account-requests', false)->assertDontSee('Ajukan Akun ke IT');
    }

    public function test_it_makes_the_account_and_it_is_linked_to_the_employee(): void
    {
        $employee = $this->employee();
        $request = AccountRequest::create(['employee_id' => $employee->id, 'requested_by' => $this->hrd->id]);

        $this->actingInProject($this->it)->get(route('erp.account-requests.index'))->assertOk()->assertSee('Budi Santoso');
        $this->get(route('erp.account-requests.show', $request))->assertOk()
            ->assertSee('value="budi"', false)                       // username from the first name
            ->assertSee('(usulan dari departemen)');

        $this->post(route('erp.account-requests.complete', $request), [
            'username' => 'budi', 'email' => 'budi@mandau.id', 'phone' => '0812999000',
            'password' => 'rahasia1', 'password_confirmation' => 'rahasia1',
            'roles' => ['general_affair'], 'projects' => [$this->project->id],
        ])->assertSessionHasNoErrors()->assertRedirect(route('erp.account-requests.index'));

        $user = User::where('username', 'budi')->firstOrFail();
        $this->assertTrue(Hash::check('rahasia1', $user->password));
        $this->assertTrue($user->hasRole('general_affair'));
        $this->assertSame([$this->project->id], $user->projects()->pluck('projects.id')->all());

        $employee->refresh();
        $this->assertSame($user->id, $employee->user_id);
        $this->assertSame('budi@mandau.id', $employee->email);
        $this->assertSame('Driver', $employee->position);              // HRD's data untouched
        $this->assertSame(1, Employee::where('name', 'Budi Santoso')->count()); // no second employee made

        $request->refresh();
        $this->assertSame('done', $request->status);
        $this->assertSame($this->it->id, $request->processed_by);

        $notice = Notification::where('user_id', $this->hrd->id)->where('type', 'account_request_done')->firstOrFail();
        $this->assertStringContainsString('budi', $notice->body);
        $this->assertStringNotContainsString('rahasia1', $notice->body);

        // done once only
        $this->post(route('erp.account-requests.complete', $request), [])->assertStatus(422);
    }

    public function test_it_rejects_with_a_reason_and_hrd_can_ask_again(): void
    {
        $employee = $this->employee();
        $request = AccountRequest::create(['employee_id' => $employee->id, 'requested_by' => $this->hrd->id]);

        $this->actingInProject($this->it)->post(route('erp.account-requests.reject', $request), [])->assertSessionHasErrors('reject_reason');
        $this->post(route('erp.account-requests.reject', $request), ['reject_reason' => 'Jabatan belum jelas'])->assertSessionHasNoErrors();

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertTrue(Notification::where('user_id', $this->hrd->id)->where('type', 'account_request_rejected')
            ->where('body', 'like', '%Jabatan belum jelas%')->exists());

        $this->actingInProject($this->hrd)->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertSee('Jabatan belum jelas')->assertSee('Ajukan Akun ke IT');
    }

    public function test_only_it_processes_and_an_admin_cannot_hand_out_superadmin(): void
    {
        $request = AccountRequest::create(['employee_id' => $this->employee()->id, 'requested_by' => $this->hrd->id]);

        $this->actingInProject($this->hrd)->get(route('erp.account-requests.index'))->assertForbidden();
        $this->post(route('erp.account-requests.reject', $request), ['reject_reason' => 'x'])->assertForbidden();
        $this->actingInProject($this->makeUser('staff'))->post(route('erp.hr.employees.account-request', $request->employee))->assertForbidden();

        $this->actingInProject($this->it)->post(route('erp.account-requests.complete', $request), [
            'username' => 'budi', 'email' => 'budi@mandau.id', 'password' => 'rahasia1', 'password_confirmation' => 'rahasia1',
            'roles' => ['superadmin'], 'projects' => [$this->project->id],
        ])->assertSessionHasErrors('roles');
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_resign_with_an_account_goes_to_it_who_deactivates_it(): void
    {
        $account = $this->makeUser('general_affair', [], ['username' => 'budi']);
        $employee = $this->employee(['user_id' => $account->id]);

        $this->actingInProject($this->hrd)->get(route('erp.hr.employees.show', $employee))->assertOk()->assertSee('Resign / Keluar');
        $this->post(route('erp.hr.employees.exit', $employee), ['exit_status' => 'resigned', 'exit_date' => '2026-12-31', 'exit_reason' => 'Pindah kerja'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'dikirim ke IT'));

        // nothing changes until IT acts
        $this->assertSame('active', $employee->fresh()->status);
        $this->assertSame('active', $account->fresh()->status);
        $request = AccountRequest::where('type', 'deactivate')->firstOrFail();
        $this->assertTrue(Notification::where('user_id', $this->it->id)->where('title', 'Pengajuan nonaktif akun')->exists());
        $this->post(route('erp.hr.employees.exit', $employee), ['exit_status' => 'resigned', 'exit_date' => '2026-12-31'])->assertSessionHas('error');

        $this->actingInProject($this->it)->get(route('erp.account-requests.show', $request))->assertOk()->assertSee('Nonaktifkan Akun');
        $this->post(route('erp.account-requests.complete', $request))->assertRedirect(route('erp.account-requests.index'));

        $this->assertSame('inactive', $account->fresh()->status);
        $employee->refresh();
        $this->assertSame('resigned', $employee->status);
        $this->assertSame('2026-12-31', $employee->exit_date->toDateString());
        $this->assertSame('Pindah kerja', $employee->exit_reason);
        $this->assertSame('done', $request->fresh()->status);
        $this->assertTrue(Notification::where('user_id', $this->hrd->id)->where('title', 'Akun sudah dinonaktifkan')->exists());

        $this->actingInProject($this->hrd)->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertSee('Resign per 31 Dec 2026')->assertDontSee('Resign / Keluar');
    }

    public function test_resign_without_an_account_takes_effect_at_once(): void
    {
        $employee = $this->employee();
        $waiting = AccountRequest::create(['employee_id' => $employee->id, 'requested_by' => $this->hrd->id]);

        $this->actingInProject($this->hrd)->post(route('erp.hr.employees.exit', $employee), ['exit_status' => 'terminated', 'exit_date' => '2026-11-30'])
            ->assertSessionHas('success');

        $this->assertSame('terminated', $employee->fresh()->status);
        $this->assertSame(1, AccountRequest::count());                  // no request to IT
        $this->assertSame('rejected', $waiting->fresh()->status);       // the account still waiting is dropped
        $this->post(route('erp.hr.employees.account-request', $employee))->assertSessionHas('error');
    }

    public function test_it_rejects_a_deactivation_and_nothing_changes(): void
    {
        $account = $this->makeUser('staff');
        $employee = $this->employee(['user_id' => $account->id]);
        $this->actingInProject($this->hrd)->post(route('erp.hr.employees.exit', $employee), ['exit_status' => 'resigned', 'exit_date' => '2026-12-31']);
        $request = AccountRequest::where('type', 'deactivate')->firstOrFail();

        $this->actingInProject($this->it)->post(route('erp.account-requests.reject', $request), ['reject_reason' => 'Masih kontrak'])->assertSessionHasNoErrors();

        $this->assertSame('active', $account->fresh()->status);
        $this->assertSame('active', $employee->fresh()->status);
        $this->assertTrue(Notification::where('user_id', $this->hrd->id)->where('body', 'like', '%Masih kontrak%')->exists());
    }

    public function test_the_menu_shows_the_waiting_count_to_it_only(): void
    {
        AccountRequest::create(['employee_id' => $this->employee()->id, 'requested_by' => $this->hrd->id]);
        $url = route('erp.account-requests.index');

        $this->actingInProject($this->it)->get(route('erp.request-form.index'))->assertOk()->assertSee($url);
        $this->actingInProject($this->hrd)->get(route('erp.request-form.index'))->assertOk()->assertDontSee($url);
    }
}
