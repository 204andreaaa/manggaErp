<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An approval step may go to "the KAM of the document's customer" instead of a
 * fixed user: RF / PO Project, kasbon, expense declaration.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('erp_approval_configs', function (Blueprint $table) {
            $table->boolean('use_customer_kam')->default(false)->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('erp_approval_configs', function (Blueprint $table) {
            $table->dropColumn('use_customer_kam');
        });
    }
};
