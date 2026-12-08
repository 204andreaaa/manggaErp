<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpProduct;
use App\Models\Erp\ErpStock;
use App\Models\Erp\ErpSupplier;

/**
 * Stock page status: Low Stock follows the product's own minimum, checked per supplier
 * row so it shows which supplier runs low. No minimum = only In Stock / Out of Stock.
 */
class StockLevelTest extends PurchaseOrderTestCase
{
    private function stockStatus(): array
    {
        $rows = $this->postJson(route('erp.stocks.datatable'), ['draw' => 1, 'start' => 0, 'length' => 50])
            ->assertOk()->json('data');

        return collect($rows)->mapWithKeys(fn ($r) => [$r['product_code'].'|'.$r['supplier'] => strip_tags($r['stock_status'])])->all();
    }

    private function stock(ErpProduct $product, float $qty, ?ErpSupplier $supplier = null): void
    {
        ErpStock::create([
            'erp_product_id' => $product->id,
            'erp_warehouse_id' => $this->warehouse->id,
            'erp_supplier_id' => ($supplier ?? $this->supplier)->id,
            'qty_on_hand' => $qty,
        ]);
    }

    public function test_low_stock_follows_the_product_minimum_per_supplier_row(): void
    {
        $this->actingInProject($this->makeUser('superadmin'));

        $cable = $this->makeProduct('PRD-CABLE', 'Kabel');
        $cable->update(['min_stock' => 5]);
        $other = ErpSupplier::create(['supplier_code' => 'SUP-B', 'name' => 'PT Supplier B']);
        $this->stock($cable, 2);
        $this->stock($cable, 8, $other);

        $noMin = $this->makeProduct('PRD-BOLT', 'Baut');
        $this->stock($noMin, 1);

        $empty = $this->makeProduct('PRD-PIPE', 'Pipa');
        $empty->update(['min_stock' => 5]);
        $this->stock($empty, 0);

        $s = $this->stockStatus();
        // minimum 5: supplier A has 2 (low), supplier B has 8 (fine)
        $this->assertStringContainsString('Low Stock', $s['PRD-CABLE|PT Supplier Test']);
        $this->assertStringContainsString('In Stock', $s['PRD-CABLE|PT Supplier B']);
        $this->assertStringContainsString('Min: 5,00', $s['PRD-CABLE|PT Supplier B']);
        $this->assertStringContainsString('In Stock', $s['PRD-BOLT|PT Supplier Test'], '1 unit is not "low" without a minimum');
        $this->assertStringContainsString('Out of Stock', $s['PRD-PIPE|PT Supplier Test']);

        ErpStock::where('erp_product_id', $cable->id)->where('erp_supplier_id', $this->supplier->id)->update(['qty_on_hand' => 6]);
        $this->assertStringContainsString('In Stock', $this->stockStatus()['PRD-CABLE|PT Supplier Test']);

        // the warehouse filter shows its code
        $this->get(route('erp.stocks.index'))->assertOk()->assertSee('Gudang Utama ('.$this->warehouse->warehouse_code.')');
    }

    public function test_the_minimum_is_saved_from_the_product_form(): void
    {
        $this->actingInProject($this->makeUser('superadmin'));

        $this->postJson(route('erp.products.store'), ['product_code' => 'PRD-X', 'name' => 'Kabel', 'buying_price' => 1, 'min_stock' => 2.5])->assertOk();
        $product = ErpProduct::where('product_code', 'PRD-X')->sole();
        $this->assertSame(2.5, $product->min_stock);

        $this->putJson(route('erp.products.update', $product->id), ['product_code' => 'PRD-X', 'name' => 'Kabel', 'buying_price' => 1, 'min_stock' => ''])->assertOk();
        $this->assertNull($product->fresh()->min_stock);

        $this->postJson(route('erp.products.store'), ['product_code' => 'PRD-Y', 'name' => 'Y', 'buying_price' => 1, 'min_stock' => -1])
            ->assertStatus(422)->assertJsonValidationErrors('min_stock');
    }
}
