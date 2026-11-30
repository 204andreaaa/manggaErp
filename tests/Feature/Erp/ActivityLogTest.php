<?php

namespace Tests\Feature\Erp;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Erp\RequestForm;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\ErpTestCase;

/**
 * Every data change (create / update / delete, in master and company databases), role and
 * company access changes and login / logout are recorded; the superadmin reads them.
 */
class ActivityLogTest extends ErpTestCase
{
    public function test_create_update_delete_of_a_company_document_are_recorded_with_old_and_new_values(): void
    {
        $staff = $this->makeUser('staff', [], ['name' => 'Rina Staff']);
        $this->actingInProject($staff);
        // as inside a request: the session holds the open company
        $this->app['request']->setLaravelSession($session = $this->app['session']->driver());
        $session->put('project_id', $this->project->id);

        $rf = RequestForm::create(['rf_no' => 'RF-LOG-001', 'record_type' => 'non_project', 'created_by_id' => $staff->id, 'status' => 'Draft', 'remark' => 'Kertas']);
        $rf->update(['remark' => 'Kertas A4', 'status' => 'Draft']);
        $rf->delete();

        $logs = ActivityLog::where('entity_type', 'RequestForm')->where('entity_id', $rf->id)->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('action')->all());

        $updated = $logs[1];
        $this->assertSame('RF-LOG-001', $updated->entity_label);
        $this->assertEquals(['remark' => ['old' => 'Kertas', 'new' => 'Kertas A4']], $updated->changes);   // unchanged status not listed
        $this->assertSame($staff->id, $updated->user_id);
        $this->assertSame('Rina Staff', $updated->user_name);
        $this->assertSame($this->project->id, $updated->project_id);
        $this->assertSame('Test Project', $updated->project_name);
    }

    public function test_passwords_and_hr_sensitive_data_are_never_written(): void
    {
        $this->actingInProject($this->makeUser('superadmin'));
        $user = $this->makeUser('staff');
        $user->update(['password' => bcrypt('rahasia-baru')]);
        $employee = Employee::create(['nik' => 'EMP-LOG1', 'name' => 'Budi', 'basic_salary' => 5000000, 'id_card_number' => '3174000011112222']);
        $employee->update(['basic_salary' => 7000000, 'position' => 'Driver']);

        $userLog = ActivityLog::where('entity_type', 'User')->where('entity_id', $user->id)->where('action', 'updated')->latest('id')->first();
        $this->assertEquals(['old' => '[disembunyikan]', 'new' => '[disembunyikan]'], $userLog->changes['password']);

        $empLogs = ActivityLog::where('entity_type', 'Employee')->where('entity_id', $employee->id)->get();
        $all = json_encode($empLogs->pluck('changes'));
        $this->assertStringNotContainsString('5000000', $all);
        $this->assertStringNotContainsString('7000000', $all);
        $this->assertStringNotContainsString('3174000011112222', $all);
        $this->assertEquals(['old' => null, 'new' => 'Driver'], $empLogs->firstWhere('action', 'updated')->changes['position']);
    }

    public function test_a_rolled_back_change_leaves_no_trace(): void
    {
        $this->actingInProject($this->makeUser('staff'));
        try {
            DB::connection('tenant')->transaction(function () {
                RequestForm::create(['rf_no' => 'RF-LOG-ROLLBACK', 'record_type' => 'non_project', 'status' => 'Draft']);
                throw new \RuntimeException('gagal');
            });
        } catch (\RuntimeException $e) {
        }

        $this->assertSame(0, ActivityLog::where('entity_label', 'RF-LOG-ROLLBACK')->count());
    }

    public function test_role_and_company_access_changes_from_the_user_form_are_recorded(): void
    {
        Role::firstOrCreate(['slug' => 'finance'], ['name' => 'Finance']);
        $target = $this->makeUser('staff', [], ['username' => 'joko', 'email' => 'joko@test.local']);
        $this->actingInProject($this->makeUser('superadmin'))->put(route('erp.users.update', $target), [
            'name' => $target->name, 'username' => 'joko', 'email' => 'joko@test.local', 'roles' => ['finance'], 'status' => 'active',
            'projects_present' => 1, 'projects' => [],
        ])->assertSessionHasNoErrors();

        $roles = ActivityLog::where('action', 'roles_changed')->where('entity_id', $target->id)->firstOrFail();
        $this->assertEquals(['list' => ['old' => 'Staff', 'new' => 'Finance']], $roles->changes);
        $access = ActivityLog::where('action', 'projects_changed')->where('entity_id', $target->id)->firstOrFail();
        $this->assertEquals(['list' => ['old' => 'Test Project', 'new' => '-']], $access->changes);
    }

    public function test_login_logout_and_a_failed_login_are_recorded(): void
    {
        $user = $this->makeUser('staff', [], ['username' => 'budi', 'password' => bcrypt('benar123')]);

        $this->post(route('login.attempt'), ['login' => 'budi', 'password' => 'salah'])->assertSessionHasErrors();
        $failed = ActivityLog::where('action', 'login_failed')->firstOrFail();
        $this->assertStringContainsString('budi', $failed->description);
        $this->assertStringNotContainsString('salah', json_encode($failed->toArray()));

        $this->post(route('login.attempt'), ['login' => 'budi', 'password' => 'benar123']);
        $this->assertTrue(ActivityLog::where('action', 'login')->where('user_id', $user->id)->exists());

        $this->post(route('logout'));
        $this->assertTrue(ActivityLog::where('action', 'logout')->where('user_id', $user->id)->exists());
    }

    public function test_only_the_superadmin_reads_the_log_and_filters_it(): void
    {
        $staff = $this->makeUser('staff', [], ['name' => 'Rina Staff']);
        $this->actingInProject($staff);
        RequestForm::create(['rf_no' => 'RF-LOG-777', 'record_type' => 'non_project', 'status' => 'Draft']);
        Employee::create(['nik' => 'EMP-LOG7', 'name' => 'Karyawan Log']);

        $this->get(route('erp.activity-logs.index'))->assertForbidden();
        $this->actingInProject($this->makeUser('admin'))->get(route('erp.activity-logs.index'))->assertForbidden();

        $this->actingInProject($this->makeUser('superadmin'));
        $this->get(route('erp.request-form.index'))->assertOk()->assertSee(route('erp.activity-logs.index'));
        $this->get(route('erp.activity-logs.index'))->assertOk()->assertSee('RF-LOG-777')->assertSee('Rina Staff')->assertSee('EMP-LOG7');
        $this->get(route('erp.activity-logs.index', ['entity_type' => 'RequestForm']))->assertOk()->assertSee('RF-LOG-777')->assertDontSee('EMP-LOG7');
        $this->get(route('erp.activity-logs.index', ['q' => 'EMP-LOG7']))->assertOk()->assertSee('EMP-LOG7')->assertDontSee('RF-LOG-777');
        $this->get(route('erp.activity-logs.index', ['user_id' => $staff->id, 'action' => 'created']))->assertOk()->assertSee('RF-LOG-777');
    }

    public function test_the_prune_command_keeps_recent_lines(): void
    {
        $old = ActivityLog::create(['action' => 'updated', 'entity_type' => 'X']);
        $old->forceFill(['created_at' => now()->subYears(6)])->save();
        $recent = ActivityLog::create(['action' => 'updated', 'entity_type' => 'X']);

        $this->artisan('activity-logs:prune')->assertSuccessful();
        $this->assertNotNull(ActivityLog::find($old->id));              // preview only

        $this->artisan('activity-logs:prune', ['--execute' => true])->assertSuccessful();
        $this->assertNull(ActivityLog::find($old->id));
        $this->assertNotNull(ActivityLog::find($recent->id));
    }
}
