<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barang Keluar (warehouse -> field, charged to a WID, at a location) and
 * Pengembalian (what is left goes back to the same stock row). Stock moves when
 * the document is verified. Usage per WID = issued - returned.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        $s = Schema::connection('tenant');

        $s->create('erp_goods_issues', function (Blueprint $table) {
            $table->id();
            $table->string('issue_no', 30)->unique();
            $table->date('date');
            $table->foreignId('erp_warehouse_id')->constrained('erp_warehouses');
            $table->foreignId('work_item_id')->constrained('erp_work_items');
            $table->string('location', 200);
            $table->text('location_note')->nullable();
            $table->string('receiver_name', 150);
            $table->text('remarks')->nullable();
            $table->string('status', 20)->default('Recorded'); // Recorded -> Issued
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        $s->create('erp_goods_issue_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('erp_goods_issue_id')->constrained('erp_goods_issues')->cascadeOnDelete();
            $table->foreignId('erp_product_id')->constrained('erp_products');
            $table->unsignedBigInteger('erp_supplier_id')->nullable();
            $table->decimal('qty', 15, 2);
            $table->string('remark')->nullable();
            $table->timestamps();
        });

        $s->create('erp_goods_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 30)->unique();
            $table->foreignId('erp_goods_issue_id')->constrained('erp_goods_issues')->cascadeOnDelete();
            $table->date('date');
            $table->string('returned_by', 150);
            $table->text('remarks')->nullable();
            $table->string('status', 20)->default('Recorded'); // Recorded -> Received
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        $s->create('erp_goods_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('erp_goods_return_id')->constrained('erp_goods_returns')->cascadeOnDelete();
            $table->foreignId('erp_goods_issue_item_id')->constrained('erp_goods_issue_items')->cascadeOnDelete();
            $table->decimal('qty', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('erp_goods_return_items');
        $s->dropIfExists('erp_goods_returns');
        $s->dropIfExists('erp_goods_issue_items');
        $s->dropIfExists('erp_goods_issues');
    }
};
