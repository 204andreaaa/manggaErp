<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices pick their customer from the master Customer. customer_name stays as
 * the name at the time (and the only customer data of older invoices).
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('erp_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable()->index()->after('company_name');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('erp_invoices', function (Blueprint $table) {
            $table->dropIndex(['customer_id']);
            $table->dropColumn('customer_id');
        });
    }
};
