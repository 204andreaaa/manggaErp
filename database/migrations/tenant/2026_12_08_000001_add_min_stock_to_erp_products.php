<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minimum stock per product: the stock page shows Low Stock when the product's
 * quantity in a warehouse is at or under it. Empty = no minimum.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('erp_products', function (Blueprint $table) {
            $table->decimal('min_stock', 15, 2)->nullable()->after('is_physical');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('erp_products', function (Blueprint $table) {
            $table->dropColumn('min_stock');
        });
    }
};
