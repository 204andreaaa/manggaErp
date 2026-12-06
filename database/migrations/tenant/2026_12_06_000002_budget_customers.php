<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance's project budget tree: Budget Parent (the yearly budget) -> Budget
 * Customer (one customer's share of that year) -> Sub Project (code project) ->
 * WID. The KAM moves from the Budget Parent to the customer.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('erp_budget_customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_parent_id')->index();
            $table->unsignedBigInteger('customer_id')->index();
            $table->decimal('allocated_budget', 20, 2)->default(0);
            $table->decimal('remaining_budget', 20, 2)->default(0);
            $table->timestamps();
            $table->unique(['budget_parent_id', 'customer_id']);
        });

        Schema::connection('tenant')->table('erp_budget_parents', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->nullable()->after('name');
        });

        Schema::connection('tenant')->table('erp_sub_projects', function (Blueprint $table) {
            $table->unsignedBigInteger('budget_customer_id')->nullable()->index()->after('budget_parent_id');
        });

        if (Schema::connection('tenant')->hasColumn('erp_budget_parents', 'kam_user_id')) {
            Schema::connection('tenant')->table('erp_budget_parents', function (Blueprint $table) {
                $table->dropColumn('kam_user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('erp_budget_parents', function (Blueprint $table) {
            $table->unsignedBigInteger('kam_user_id')->nullable()->after('name');
            $table->dropColumn('year');
        });
        Schema::connection('tenant')->table('erp_sub_projects', function (Blueprint $table) {
            $table->dropIndex(['budget_customer_id']);
            $table->dropColumn('budget_customer_id');
        });
        Schema::connection('tenant')->dropIfExists('erp_budget_customers');
    }
};
