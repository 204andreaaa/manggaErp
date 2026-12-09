<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retur ke Supplier (RS-): goods from a received GR go back to the supplier. After one
 * approval, stock goes down and the PO line's received qty goes down. The supplier either
 * replaces the goods or the PO is reduced.
 *
 * Saldo Supplier: money paid to a supplier above what a PO now costs (after a revision or
 * a return). Finance closes it with a refund from the supplier or by offsetting it against
 * a termin of another PO to the same supplier.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('erp_supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 40)->unique();
            $table->unsignedBigInteger('erp_goods_receipt_id')->index();
            $table->unsignedBigInteger('erp_purchase_order_id')->index();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('erp_warehouse_id')->nullable();
            $table->date('date');
            $table->string('reason', 50);
            $table->string('follow_up', 20); // replace | reduce_po
            $table->text('notes')->nullable();
            $table->string('attachment')->nullable();
            $table->string('status', 20)->default('Recorded'); // Recorded | Returned | Rejected
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedBigInteger('approved_by_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_note')->nullable();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('erp_supplier_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erp_supplier_return_id')->index('erp_sri_return_idx');
            $table->unsignedBigInteger('erp_goods_receipt_item_id')->index('erp_sri_gr_item_idx');
            $table->unsignedBigInteger('erp_purchase_order_item_id')->index('erp_sri_po_item_idx');
            $table->unsignedBigInteger('erp_product_id')->nullable();
            $table->decimal('qty', 15, 2);
            $table->string('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('erp_supplier_credits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('supplier_id')->index();
            $table->unsignedBigInteger('erp_purchase_order_id')->nullable()->index();
            $table->string('source');
            $table->decimal('amount', 20, 2);
            $table->decimal('remaining', 20, 2);
            $table->string('status', 20)->default('Open'); // Open | Closed
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('erp_supplier_credit_settlements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erp_supplier_credit_id')->index('erp_scs_credit_idx');
            $table->string('type', 20); // refund | offset
            $table->decimal('amount', 20, 2);
            $table->date('date');
            $table->unsignedBigInteger('erp_payment_advice_detail_id')->nullable()->index('erp_scs_termin_idx');
            $table->string('reference')->nullable();
            $table->string('proof')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        // a termin paid partly from supplier credit: transfer = payment amount - credit_offset
        Schema::connection('tenant')->table('erp_payment_advice_details', function (Blueprint $table) {
            $table->decimal('credit_offset', 20, 2)->default(0)->after('payment_amount_with_tax');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('erp_payment_advice_details', function (Blueprint $table) {
            $table->dropColumn('credit_offset');
        });
        Schema::connection('tenant')->dropIfExists('erp_supplier_credit_settlements');
        Schema::connection('tenant')->dropIfExists('erp_supplier_credits');
        Schema::connection('tenant')->dropIfExists('erp_supplier_return_items');
        Schema::connection('tenant')->dropIfExists('erp_supplier_returns');
    }
};
