<?php

namespace Tests;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/**
 * Base for ERP feature tests. The master and tenant test databases are rebuilt
 * from the migrations once per test run; every test then runs inside a
 * transaction on both connections that is rolled back afterwards.
 */
abstract class ErpTestCase extends TestCase
{
    private const CONNECTIONS = ['master', 'tenant'];

    private static bool $migrated = false;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useSeparateDatabasesIfAsked();

        // Migrations first (MySQL commits on DDL), then the per-test transactions.
        if (!self::$migrated) {
            Artisan::call('migrate:fresh', ['--database' => 'master', '--path' => 'database/migrations/master', '--force' => true]);
            Artisan::call('migrate:fresh', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
            self::$migrated = true;
        }
        $this->beginTestTransactions();

        $tenant = config('database.connections.tenant');
        $this->project = Project::create([
            'name' => 'Test Project',
            'db_name' => $tenant['database'],
            'db_host' => $tenant['host'],
            'db_port' => (string) $tenant['port'],
            'db_username' => $tenant['username'],
            'db_password' => $tenant['password'],
            'is_active' => true,
        ]);
    }

    /**
     * TEST_DB_SUFFIX=foo runs on mangga_test_master_foo / mangga_test_tenant_foo
     * (created if missing), so several test runs can go at the same time
     * without rebuilding each other's databases.
     */
    private function useSeparateDatabasesIfAsked(): void
    {
        $suffix = preg_replace('/[^a-z0-9_]/', '', strtolower((string) getenv('TEST_DB_SUFFIX')));
        if ($suffix === '') {
            return;
        }

        $server = config('database.connections.master');
        $pdo = new \PDO("mysql:host={$server['host']};port={$server['port']}", $server['username'], $server['password']);
        foreach (self::CONNECTIONS as $name) {
            $database = "mangga_test_{$name}_{$suffix}";
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            config(["database.connections.{$name}.database" => $database]);
            $this->app['db']->purge($name);
        }
    }

    private function beginTestTransactions(): void
    {
        $db = $this->app['db'];
        // as Laravel's DatabaseTransactions: the per-test transaction does not hold back
        // "after commit" work (the activity log), only the transactions the app opens do
        $this->app->instance('db.transactions', $manager = new \Illuminate\Foundation\Testing\DatabaseTransactionsManager(self::CONNECTIONS));
        foreach (self::CONNECTIONS as $name) {
            $connection = $db->connection($name);
            $connection->setTransactionManager($manager);
            $dispatcher = $connection->getEventDispatcher();
            $connection->unsetEventDispatcher();
            $connection->beginTransaction();
            $connection->setEventDispatcher($dispatcher);
        }

        $this->beforeApplicationDestroyed(function () use ($db) {
            foreach (self::CONNECTIONS as $name) {
                $connection = $db->connection($name);
                $dispatcher = $connection->getEventDispatcher();
                $connection->unsetEventDispatcher();
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
                $connection->setEventDispatcher($dispatcher);
                $connection->disconnect();
            }
        });
    }

    /**
     * A user with the given role. `$permissions` are the role's permission keys
     * (e.g. 'request_forms.create'); superadmin/admin pass every check anyway.
     */
    protected function makeUser(string $roleSlug = 'staff', array $permissions = [], array $attributes = []): User
    {
        $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => Str::headline($roleSlug)]);
        // like production: division / job roles carry their standard permissions
        // (RolePermissionSeeder) and every role may raise Request Forms
        $standard = \Database\Seeders\Launch\RolePermissionSeeder::for($roleSlug)['permissions'] ?? [];
        $role->permissions = array_values(array_unique(array_merge(
            $role->permissions ?? [], $standard, \Database\Seeders\Core\RoleSeeder::RF_FOR_EVERYONE, $permissions
        )));
        $role->save();

        $user = User::create(array_merge([
            'name' => Str::headline($roleSlug).' '.Str::random(4),
            'username' => $roleSlug.'_'.Str::lower(Str::random(8)),
            'email' => Str::lower(Str::random(10)).'@test.local',
            'password' => bcrypt('secret'),
            'status' => 'active',
        ], $attributes));
        $user->roles()->attach($role->id);
        $this->project->users()->attach($user->id);

        return $user->fresh();
    }

    /** Put `$user` in a department (employee record + master department), which non-project RFs need. */
    protected function giveDepartment(User $user, string $name = 'General Affair'): \App\Models\Department
    {
        $department = \App\Models\Department::firstOrCreate(['name' => $name], ['code' => Str::upper(Str::slug($name)), 'status' => 'active']);
        \App\Models\Employee::updateOrCreate(['user_id' => $user->id], [
            'nik' => sprintf('EMP-%04d', $user->id), 'name' => $user->name, 'department' => $department->name,
        ]);
        $user->unsetRelation('employee');

        return $department;
    }

    /**
     * Put the RF on its (one) PR, every line at its full RF qty unless `$qty` [item id => qty]
     * says otherwise. A PO can only be made from lines on the PR.
     */
    protected function addPr(\App\Models\Erp\RequestForm $rf, array $qty = []): \App\Models\Erp\PurchaseRequest
    {
        $pr = \App\Models\Erp\PurchaseRequest::create([
            'pr_no' => 'PR-T-'.Str::random(8), 'request_form_id' => $rf->id, 'requestor' => 'Test',
            'pr_date' => now(), 'status' => 'Submitted', 'expense_type_id' => $rf->expense_type_id,
        ]);
        foreach ($rf->items()->get() as $item) {
            $pr->items()->create([
                'request_form_item_id' => $item->id, 'required_qty' => $item->qty,
                'pr_requested_qty' => $qty[$item->id] ?? $item->qty,
            ]);
        }

        return $pr;
    }

    /** Log in as `$user` inside the test project (what picking a project does). */
    protected function actingInProject(User $user): static
    {
        return $this->actingAs($user)->withSession(['project_id' => $this->project->id]);
    }
}
