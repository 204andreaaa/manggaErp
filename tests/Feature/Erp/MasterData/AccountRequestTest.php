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

    public function test_hrd_takes_back_someone_who_left_and_it_switches_the_old_account_on(): void
    {
        $account = $this->makeUser('general_affair', [], ['username' => 'budi', 'email' => 'budi@mandau.id', 'status' => 'inactive']);
        $employee = $this->employee(['user_id' => $account->id, 'status' => 'resigned', 'join_date' => '2024-01-02',
            'exit_date' => '2025-06-30', 'exit_reason' => 'Pindah kerja', 'employment_status' => 'contract']);

        $this->actingInProject($this->hrd)->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertSee('Aktifkan Kembali')->assertDontSee('Resign / Keluar');

        $this->post(route('erp.hr.employees.rehire', $employee), [
            'join_date' => '2026-12-01', 'employment_status' => 'permanent', 'department' => 'General Affair', 'position' => 'Koordinator Driver',
            'request_account' => 1, 'account_notes' => 'balik lagi',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'akun lama'));

        // same record, active again; the old period is kept
        $employee->refresh();
        $this->assertSame('active', $employee->status);
        $this->assertSame('2026-12-01', $employee->join_date->toDateString());
        $this->assertNull($employee->exit_date);
        $this->assertSame('Koordinator Driver', $employee->position);
        $period = $employee->employmentPeriods()->firstOrFail();
        $this->assertSame('2024-01-02', $period->join_date->toDateString());
        $this->assertSame('2025-06-30', $period->exit_date->toDateString());
        $this->assertSame('resigned', $period->exit_status);
        $this->assertSame('Driver', $period->position);
        $this->assertSame('inactive', $account->fresh()->status);   // the account waits for IT

        $this->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertSee('Riwayat Masa Kerja')->assertSee('02 Jan 2024')->assertDontSee('Ajukan Aktifkan Akun');

        $request = AccountRequest::where('type', 'reactivate')->firstOrFail();
        $this->assertTrue(Notification::where('user_id', $this->it->id)->where('title', 'Pengajuan aktifkan akun')->exists());

        $this->actingInProject($this->it)->get(route('erp.account-requests.show', $request))->assertOk()->assertSee('value="budi@mandau.id"', false);
        $this->post(route('erp.account-requests.complete', $request), [
            'email' => 'budi.baru@mandau.id', 'password' => 'baru1234', 'password_confirmation' => 'baru1234',
        ])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame('active', $account->status);
        $this->assertSame('budi.baru@mandau.id', $account->email);
        $this->assertTrue(Hash::check('baru1234', $account->password));
        $this->assertSame('budi.baru@mandau.id', $employee->fresh()->email);
        $this->assertTrue(Notification::where('user_id', $this->hrd->id)->where('title', 'Akun sudah diaktifkan kembali')->exists());
    }

    public function test_rehire_without_an_old_account_can_ask_for_a_new_one_and_needs_hrd(): void
    {
        $employee = $this->employee(['status' => 'terminated', 'exit_date' => '2025-01-31']);
        $payload = ['join_date' => '2026-12-01', 'employment_status' => 'contract', 'department' => 'General Affair', 'position' => 'Driver'];

        $this->actingInProject($this->makeUser('staff'))->post(route('erp.hr.employees.rehire', $employee), $payload)->assertForbidden();

        $this->actingInProject($this->hrd)->post(route('erp.hr.employees.rehire', $employee), $payload + ['request_account' => 1])->assertSessionHasNoErrors();
        $this->assertSame('active', $employee->fresh()->status);
        $this->assertSame('create', AccountRequest::firstOrFail()->type);

        // already active: nothing to take back
        $this->post(route('erp.hr.employees.rehire', $employee), $payload)->assertSessionHas('error');
        $this->assertSame(1, $employee->employmentPeriods()->count());
    }

    public function test_hrd_asks_for_access_to_both_companies_and_it_starts_from_that(): void
    {
        $imprima = \App\Models\Project::create(['name' => 'Imprima', 'legal_name' => 'PT Intertel Media Prima', 'db_name' => 'mangga_test_unused_'.uniqid(), 'is_active' => true]);
        $superadmin = $this->makeUser('superadmin');

        $this->actingInProject($this->hrd)->get(route('erp.hr.employees.create'))->assertOk()->assertSee('Butuh akses ke perusahaan');
        $this->post(route('erp.hr.employees.store'), [
            'name' => 'Budi Santoso', 'project_id' => $this->project->id, 'employment_status' => 'contract',
            'department' => 'General Affair', 'position' => 'Driver',
            'request_account' => 1, 'account_projects' => [$imprima->id],
        ])->assertSessionHasNoErrors();

        // the contract company always comes along
        $request = AccountRequest::firstOrFail();
        $this->assertEqualsCanonicalizing([$this->project->id, $imprima->id], $request->requested_projects);

        $this->actingInProject($superadmin)->get(route('erp.account-requests.show', $request))->assertOk()
            ->assertSee('Akses diminta HRD')
            ->assertSee('value="'.$imprima->id.'" id="proj'.$imprima->id.'" checked', false);

        $this->post(route('erp.account-requests.complete', $request), [
            'username' => 'budi', 'email' => 'budi@mandau.id', 'password' => 'rahasia1', 'password_confirmation' => 'rahasia1',
            'roles' => ['general_affair'], 'projects' => [$this->project->id, $imprima->id],
        ])->assertSessionHasNoErrors();

        // the employee page shows the contract company and the other one
        $employee = Employee::where('name', 'Budi Santoso')->first();
        $this->actingInProject($this->hrd)->get(route('erp.hr.employees.show', $employee))->assertOk()
            ->assertSee('Perusahaan (kontrak &amp; gaji)', false)->assertSee('Juga bekerja di')->assertSee('Imprima');
    }

    public function test_master_data_pages_say_they_apply_to_every_company(): void
    {
        $this->actingInProject($this->makeUser('superadmin'));

        foreach (['erp.users.index', 'erp.roles.index', 'erp.account-requests.index', 'erp.hr.employees.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('Berlaku untuk semua perusahaan');
        }
    }

    public function test_the_menu_shows_the_waiting_count_to_it_only(): void
    {
        AccountRequest::create(['employee_id' => $this->employee()->id, 'requested_by' => $this->hrd->id]);
        $url = route('erp.account-requests.index');

        $this->actingInProject($this->it)->get(route('erp.request-form.index'))->assertOk()->assertSee($url);
        $this->actingInProject($this->hrd)->get(route('erp.request-form.index'))->assertOk()->assertDontSee($url);
    }
}
