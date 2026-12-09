<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Area and Work Type used to be typed freely on the Annual Budget Plan. Every
 * value this company already used goes into the master list (once), so old
 * plans keep matching and the values can be picked from the dropdown.
 * Needs the master migration create_budget_lookups_table to have run first.
 */
return new class extends Migration {
    protected $connection = 'tenant';

    public function up(): void
    {
        $now = now();
        foreach (['area', 'work_type'] as $kind) {
            $names = DB::connection('tenant')->table('erp_annual_budget_plans')
                ->whereNotNull($kind)->where($kind, '!=', '')
                ->distinct()->pluck($kind)->map(fn ($v) => trim($v))->unique();
            DB::connection('master')->table('budget_lookups')->insertOrIgnore($names->map(fn ($name) => [
                'kind' => $kind, 'name' => $name, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ])->values()->all());
        }
    }

    public function down(): void
    {
        // the master list is shared by every company: nothing is removed
    }
};
