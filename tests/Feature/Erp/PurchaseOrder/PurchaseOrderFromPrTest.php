<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\PurchaseRequest;

/**
 * A PO is made from the RF's one PR: only lines on the PR are offered, the qty starts at
 * the PR qty, and a PO line may not order more than the PR asked for.
 */
class PurchaseOrderFromPrTest extends PurchaseOrderTestCase
{
    private function line($item, float $qty): array
    {
        return ['request_form_item_id' => $item->id, 'qty' => $qty, 'unit_cost' => 1_000, 'tax' => 0, 'remarks' => null];
    }

    public function test_the_create_page_offers_only_pr_lines_at_the_pr_qty(): void
    {
        $rf = $this->makeApprovedRf([['name' => 'Kabel', 'qty' => 10], ['name' => 'Tiang', 'qty' => 3]]);
        [$kabel, $tiang] = $rf->items->all();
        // the PR takes 6 of the 10 Kabel and leaves Tiang out
        PurchaseRequest::query()->delete();
        $pr = $this->addPr($rf, [$kabel->id => 6]);
        $pr->items()->where('request_form_item_id', $tiang->id)->delete();

        $html = $this->actingInProject($this->makeUser('procurement'))
            ->get(route('erp.purchase-orders.create', $rf))->assertOk()->getContent();
        $this->assertStringContainsString('Kabel', $html);
        $this->assertStringNotContainsString('Tiang', $html, 'a line that is not on the PR is not offered');
        $this->assertStringContainsString('max="6" data-max="6"', $html);
        $this->assertStringContainsString('function checkPoQty()', $html);

        $this->post(route('erp.purchase-orders.store'), $this->storePayload($rf, [], [$this->line($tiang, 1)]))
            ->assertSessionHasErrors(['items.0.qty' => 'Tiang belum ada di PR, jadi belum bisa di-PO.']);
        $this->post(route('erp.purchase-orders.store'), $this->storePayload($rf, [], [$this->line($kabel, 7)]))
            ->assertSessionHasErrors(['items.0.qty' => 'Qty PO Kabel melebihi qty PR (maksimal 6).']);
        $this->assertSame(0, ErpPurchaseOrder::count());

        // less than the PR is fine
        $this->post(route('erp.purchase-orders.store'), $this->storePayload($rf, [], [$this->line($kabel, 5)]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ErpPurchaseOrder::count());
    }

    public function test_editing_a_po_cannot_go_over_the_pr_qty(): void
    {
        $rf = $this->makeApprovedRf([['name' => 'Kabel', 'qty' => 10]]);
        $kabel = $rf->items->first();
        $buyer = $this->makeUser('procurement');
        $po = $this->createPoViaHttp($buyer, $rf, [], [$this->line($kabel, 8)]);
        $update = fn (float $qty) => $this->put(route('erp.purchase-orders.update', $po), [
            'supplier_id' => $this->supplier->id, 'erp_warehouse_id' => $this->warehouse->id,
            'date' => now()->toDateString(), 'payment_method' => 'Cash', 'items' => [$this->line($kabel, $qty)],
        ]);

        $this->actingInProject($buyer)->get(route('erp.purchase-orders.edit', $po))->assertOk()
            ->assertSee('max="10" data-max="10"', false);
        $update(11)->assertSessionHasErrors(['items.0.qty' => 'Qty PO Kabel melebihi qty PR (maksimal 10).']);
        $this->assertEquals(8, $po->fresh()->items->first()->qty);
        $update(10)->assertSessionHasNoErrors();
        $this->assertEquals(10, $po->fresh()->items->first()->qty);

        // a PO line with no PR (made before PRs were required) is not capped
        PurchaseRequest::query()->delete();
        $update(12)->assertSessionHasNoErrors();
        $this->assertEquals(12, $po->fresh()->items->first()->qty);
    }
}
