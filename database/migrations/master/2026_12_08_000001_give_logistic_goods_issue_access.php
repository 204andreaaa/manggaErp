<?php

use Database\Seeders\Launch\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Barang Keluar: Head of Logistic gets view/create/verify/delete, Logistik staff
 * view/create; both get the menu. Other roles can be given goods_issues.* from Roles.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        foreach (['head_logistic', 'logistik'] as $slug) {
            $role = DB::connection('master')->table('roles')->where('slug', $slug)->first();
            $target = RolePermissionSeeder::for($slug);
            if (!$role || !$target) {
                continue;
            }
            $add = array_values(array_filter($target['permissions'], fn ($p) => str_starts_with($p, 'goods_issues.')));
            $permissions = json_decode($role->permissions ?? '[]', true) ?: [];
            $menus = json_decode($role->menu_keys ?? '[]', true) ?: [];
            DB::connection('master')->table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique(array_merge($permissions, $add)))),
                'menu_keys' => json_encode(array_values(array_unique(array_merge($menus, ['goods_issues'])))),
            ]);
        }
    }

    public function down(): void
    {
        // not reversible: other changes to these roles may have happened since
    }
};
