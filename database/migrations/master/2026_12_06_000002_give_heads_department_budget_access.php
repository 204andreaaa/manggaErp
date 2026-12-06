<?php

use Database\Seeders\Launch\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Anggaran Departemen: each division head enters the budget of their own
 * department. Other roles can be given department_budgets.manage from Roles.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        foreach (RolePermissionSeeder::DEPARTMENT_BUDGET_HEADS as $slug) {
            $role = DB::connection('master')->table('roles')->where('slug', $slug)->first();
            if (!$role) {
                continue;
            }
            $current = json_decode($role->permissions ?? '[]', true) ?: [];
            DB::connection('master')->table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique(array_merge($current, ['department_budgets.manage'])))),
            ]);
        }
    }

    public function down(): void
    {
        // not reversible: other changes to these roles may have happened since
    }
};
