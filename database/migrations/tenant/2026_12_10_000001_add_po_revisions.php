<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Editing a PO after it went to approval:
 * - PPN as a percentage per PO line (tax stays the nominal, computed from it),
 * - the total that was submitted / last approved, so an edit knows whether it needs a new approval round,
 * - a revision log (who changed what, total before / after).
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('erp_purchase_order_items', function (Blueprint $table) {
            $table->decimal('tax_percent', 5, 2)->nullable()->after('unit_cost');
        });

        Schema::connection('tenant')->table('erp_purchase_orders', function (Blueprint $table) {
            $table->decimal('submitted_total', 20, 2)->nullable()->after('total_po_amount_with_tax');
            $table->decimal('approved_total', 20, 2)->nullable()->after('submitted_total');
            $table->unsignedInteger('revision_no')->default(0)->after('approved_total');
        });

        Schema::connection('tenant')->create('erp_purchase_order_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_order_id')->index();
            $table->unsignedInteger('revision_no');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status_before', 30);
            $table->string('status_after', 30);
            $table->decimal('total_before', 20, 2);
            $table->decimal('total_after', 20, 2);
            $table->decimal('basis_total', 20, 2)->nullable(); // the submitted / approved total it was compared with
            $table->boolean('needs_reapproval')->default(false);
            $table->json('changes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('erp_purchase_order_revisions');
        Schema::connection('tenant')->table('erp_purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['submitted_total', 'approved_total', 'revision_no']);
        });
        Schema::connection('tenant')->table('erp_purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('tax_percent');
        });
    }
};
