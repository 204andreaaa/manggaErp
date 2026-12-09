<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\PurchaseRequest;

/**
 * A PO is made from the RF's one PR: only lines on the PR are offered, the qty starts at
 * the PR qty, and the qty may then be changed freely (more or less than the PR / RF).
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
        $this->assertMatchesRegularExpression('/name="items\[0\]\[qty\]"[^>]*value="6"/', $html);
        $this->assertStringNotContainsString('readonly tabindex="-1"', $html);

        $this->post(route('erp.purchase-orders.store'), $this->storePayload($rf, [], [$this->line($tiang, 1)]))
            ->assertSessionHasErrors(['items.0.qty' => 'Tiang belum ada di PR, jadi belum bisa di-PO.']);
        $this->assertSame(0, ErpPurchaseOrder::count());

        // more than the PR (and the RF) is allowed
        $this->post(route('erp.purchase-orders.store'), $this->storePayload($rf, [], [$this->line($kabel, 12)]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ErpPurchaseOrder::count());
    }

    public function test_editing_a_draft_po_changes_the_qty_freely(): void
    {
        $rf = $this->makeApprovedRf([['name' => 'Kabel', 'qty' => 10]]);
        $kabel = $rf->items->first();
        $buyer = $this->makeUser('procurement');
        $po = $this->createPoViaHttp($buyer, $rf, [], [$this->line($kabel, 10)]);
        $update = fn (float $qty) => $this->put(route('erp.purchase-orders.update', $po), [
            'supplier_id' => $this->supplier->id, 'erp_warehouse_id' => $this->warehouse->id,
            'date' => now()->toDateString(), 'payment_method' => 'Cash', 'items' => [$this->line($kabel, $qty)],
        ]);

        $this->actingInProject($buyer)->get(route('erp.purchase-orders.edit', $po))->assertOk()
            ->assertDontSee('readonly tabindex="-1"', false);
        $update(8)->assertSessionHasNoErrors();
        $this->assertEquals(8, $po->fresh()->items->first()->qty);
        $update(11)->assertSessionHasNoErrors();
        $this->assertEquals(11, $po->fresh()->items->first()->qty);

        // a PO line with no PR (made before PRs were required) stays editable
        PurchaseRequest::query()->delete();
        $update(12)->assertSessionHasNoErrors();
        $this->assertEquals(12, $po->fresh()->items->first()->qty);
    }
}
