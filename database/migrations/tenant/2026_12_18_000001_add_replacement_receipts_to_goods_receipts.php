<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Barang pengganti retur ("Ganti barang") is received inside the GR it was returned from:
 * the receipt is still its own goods receipt row (date, surat jalan, verification, stock),
 * linked to the return and to the original GR so pages show it under that GR.
 *
 * Returns approved before this change had their replacement received on an ordinary GR,
 * so they are marked as handled and do not hold back qty on new GRs.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('erp_goods_receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_gr_id')->nullable()->index();
            $table->unsignedBigInteger('erp_supplier_return_id')->nullable()->index();
        });

        Schema::connection('tenant')->table('erp_supplier_returns', function (Blueprint $table) {
            $table->boolean('replacement_legacy')->default(false);
        });

        DB::connection('tenant')->table('erp_supplier_returns')
            ->where('follow_up', 'replace')->where('status', 'Returned')
            ->update(['replacement_legacy' => true]);
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('erp_goods_receipts', function (Blueprint $table) {
            $table->dropColumn(['parent_gr_id', 'erp_supplier_return_id']);
        });
        Schema::connection('tenant')->table('erp_supplier_returns', function (Blueprint $table) {
            $table->dropColumn('replacement_legacy');
        });
    }
};
