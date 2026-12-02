<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Budget plan details and expense declarations point to the master expense type
 * (by id) instead of holding its name, so renaming a type keeps every record.
 * Needs the master `expense_types` table (run master:migrate first). A name the
 * master list does not know yet is added to it, so no record loses its type.
 */
return new class extends Migration {
    public function up(): void
    {
        $master = DB::connection('master');
        if (!Schema::connection('master')->hasTable('expense_types')) {
            throw new RuntimeException('Tabel master expense_types belum ada: jalankan master:migrate dulu.');
        }

        $idFor = function (?string $name) use ($master): ?int {
            $name = trim((string) $name);
            if ($name === '') {
                return null;
            }
            $id = $master->table('expense_types')->where('name', $name)->value('id');
            if (!$id) {
                $code = Str::upper(Str::limit(Str::slug($name, '_'), 30, ''));
                while ($master->table('expense_types')->where('code', $code)->exists()) {
                    $code = Str::limit($code, 26, '').'_'.random_int(10, 99);
                }
                $id = $master->table('expense_types')->insertGetId([
                    'code' => $code, 'name' => $name, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return (int) $id;
        };

        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_type_id')->nullable()->after('monthly_budget_plan_id');
        });
        Schema::table('erp_expense_declarations', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_type_id')->nullable()->after('budget_plan_detail_id');
        });

        foreach (['erp_budget_plan_details', 'erp_expense_declarations'] as $table) {
            foreach (DB::table($table)->whereNotNull('expense_type')->distinct()->pluck('expense_type') as $name) {
                DB::table($table)->where('expense_type', $name)->update(['expense_type_id' => $idFor($name)]);
            }
        }

        // the new unique index first: MySQL keeps the monthly plan foreign key on it
        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->unique(['monthly_budget_plan_id', 'expense_type_id', 'is_indirect'], 'budget_detail_unique_expense_type_id');
        });
        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->dropUnique('budget_detail_unique_expense_type');
            $table->dropColumn('expense_type');
        });
        Schema::table('erp_expense_declarations', function (Blueprint $table) {
            $table->dropColumn('expense_type');
            $table->index('expense_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->string('expense_type')->nullable()->after('monthly_budget_plan_id');
        });
        Schema::table('erp_expense_declarations', function (Blueprint $table) {
            $table->string('expense_type')->nullable()->after('budget_plan_detail_id');
        });

        $names = DB::connection('master')->table('expense_types')->pluck('name', 'id');
        foreach (['erp_budget_plan_details', 'erp_expense_declarations'] as $table) {
            foreach ($names as $id => $name) {
                DB::table($table)->where('expense_type_id', $id)->update(['expense_type' => $name]);
            }
        }

        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->unique(['monthly_budget_plan_id', 'expense_type', 'is_indirect'], 'budget_detail_unique_expense_type');
        });
        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->dropUnique('budget_detail_unique_expense_type_id');
            $table->dropColumn('expense_type_id');
        });
        Schema::table('erp_expense_declarations', function (Blueprint $table) {
            $table->dropIndex(['expense_type_id']);
            $table->dropColumn('expense_type_id');
        });
    }
};
