<?php

use Database\Seeders\Launch\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retur ke Supplier (supplier_returns.*) and Saldo Supplier (supplier_credits.*):
 * existing roles get what RolePermissionSeeder now lists for them (Logistik creates
 * returns, Head of Logistic approves; Finance manages supplier credit; Procurement and
 * CEO view), plus the matching menus.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        $menus = ['supplier_returns', 'supplier_credits'];
        foreach (array_keys(RolePermissionSeeder::matrix()) as $slug) {
            $role = DB::connection('master')->table('roles')->where('slug', $slug)->first();
            $target = RolePermissionSeeder::for($slug);
            if (!$role || !$target) {
                continue;
            }
            $add = array_values(array_filter($target['permissions'], fn ($p) => str_starts_with($p, 'supplier_returns.') || str_starts_with($p, 'supplier_credits.')));
            $addMenus = array_values(array_intersect($target['menu_keys'], $menus));
            if (!$add && !$addMenus) {
                continue;
            }
            $permissions = json_decode($role->permissions ?? '[]', true) ?: [];
            $current = json_decode($role->menu_keys ?? '[]', true) ?: [];
            DB::connection('master')->table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique(array_merge($permissions, $add)))),
                'menu_keys' => json_encode(array_values(array_unique(array_merge($current, $addMenus)))),
            ]);
        }
    }

    public function down(): void
    {
        // not reversible: other changes to these roles may have happened since
    }
};
