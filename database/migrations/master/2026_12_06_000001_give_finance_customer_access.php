<?php

use Database\Seeders\Launch\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New master Customer: Finance manages it (the head may also delete an unused
 * one), the CEO looks, project roles may look (they pick the customer of a
 * code project). Other roles can be given it from the Role page.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        foreach (RolePermissionSeeder::CUSTOMER_GRANTS as $slug => [$permissions, $menus]) {
            $role = DB::connection('master')->table('roles')->where('slug', $slug)->first();
            if (!$role) {
                continue;
            }

            $current = json_decode($role->permissions ?? '[]', true) ?: [];
            $menuKeys = json_decode($role->menu_keys ?? '[]', true) ?: [];

            DB::connection('master')->table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique(array_merge($current, $permissions)))),
                'menu_keys' => json_encode(array_values(array_unique(array_merge($menuKeys, $menus)))),
            ]);
        }
    }

    public function down(): void
    {
        // not reversible: other changes to these roles may have happened since
    }
};
