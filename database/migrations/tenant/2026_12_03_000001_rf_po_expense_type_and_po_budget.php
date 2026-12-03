<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RF / PR / PO carry ONE master expense type (expense_type_id) instead of the seven
 * "Expense Categories" checkboxes; the first ticked box becomes the type. RF lines
 * keep the Annual Plan keys (area / work type / subtype) beside their WID, a PO line
 * remembers the Budget Plan Detail it books, and a detail keeps its approved PO total.
 * Needs the master `expense_types` table (run master:migrate first).
 */
return new class extends Migration {
    /** checkbox column => master expense type code, in the order the form showed them */
    private const FLAGS = [
        'expense_material_equipment' => 'MATERIALS',
        'expense_material_subcon' => 'MATERIALS_SUBCON',
        'expense_transportation' => 'TRANSPORT',
        'expense_personnel' => 'PERSONNEL',
        'expense_office' => 'OFFICE',
        'expense_other' => 'OTHER',
        'expense_utilities' => 'UTILITIES',
    ];

    private const TABLES = ['request_forms', 'erp_purchase_requests', 'erp_purchase_orders'];

    public function up(): void
    {
        if (!Schema::connection('master')->hasTable('expense_types')) {
            throw new RuntimeException('Tabel master expense_types belum ada: jalankan master:migrate dulu.');
        }
        $ids = DB::connection('master')->table('expense_types')->pluck('id', 'code');

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('expense_type_id')->nullable()->after('id')->index();
            });
            foreach (self::FLAGS as $column => $code) {
                if (isset($ids[$code])) {
                    DB::table($name)->whereNull('expense_type_id')->where($column, true)
                        ->update(['expense_type_id' => $ids[$code]]);
                }
            }
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(array_keys(self::FLAGS));
            });
        }

        Schema::table('request_form_items', function (Blueprint $table) {
            $table->string('area')->nullable()->after('wid');
            $table->string('work_type')->nullable()->after('area');
            $table->string('work_subtype')->nullable()->after('work_type');
        });

        Schema::table('erp_purchase_order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('budget_plan_detail_id')->nullable()->after('request_form_item_id')->index();
        });

        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->decimal('actual_purchase_order', 20, 2)->default(0)->after('actual_expense_without_advance');
        });
    }

    public function down(): void
    {
        Schema::table('erp_budget_plan_details', function (Blueprint $table) {
            $table->dropColumn('actual_purchase_order');
        });
        Schema::table('erp_purchase_order_items', function (Blueprint $table) {
            $table->dropIndex(['budget_plan_detail_id']);
            $table->dropColumn('budget_plan_detail_id');
        });
        Schema::table('request_form_items', function (Blueprint $table) {
            $table->dropColumn(['area', 'work_type', 'work_subtype']);
        });

        $codes = Schema::connection('master')->hasTable('expense_types')
            ? DB::connection('master')->table('expense_types')->pluck('code', 'id') : collect();

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                foreach (array_keys(self::FLAGS) as $column) {
                    $table->boolean($column)->default(false);
                }
            });
            foreach (DB::table($name)->whereNotNull('expense_type_id')->distinct()->pluck('expense_type_id') as $id) {
                $column = array_search($codes[$id] ?? null, self::FLAGS, true);
                if ($column) {
                    DB::table($name)->where('expense_type_id', $id)->update([$column => true]);
                }
            }
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['expense_type_id']);
                $table->dropColumn('expense_type_id');
            });
        }
    }
};
