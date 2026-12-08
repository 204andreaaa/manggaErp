<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpGoodsIssue;
use App\Models\Erp\ErpGoodsReturn;
use App\Models\Erp\ErpProduct;
use App\Models\Erp\ErpStock;
use App\Models\Erp\ErpSupplier;
use App\Models\Erp\ErpWorkItem;
use App\Models\User;
use App\Services\GoodsIssueStock;

/**
 * Barang Keluar: warehouse -> WID at a location; stock goes down when verified.
 * Pengembalian puts the leftover back into the same stock row. Used = out - back.
 */
class GoodsIssueTest extends PurchaseOrderTestCase
{
    private ErpProduct $cable;

    private ErpWorkItem $wid;

    private User $staff;

    private User $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cable = $this->makeProduct('PRD-CABLE', 'Kabel ADSS');
        $this->wid = $this->makeWorkItem();
        $this->staff = $this->makeUser('logistik');
        $this->head = $this->makeUser('head_logistic');
    }

    private function stock(float $qty, ?ErpSupplier $supplier = null): ErpStock
    {
        return ErpStock::create([
            'erp_product_id' => $this->cable->id,
            'erp_warehouse_id' => $this->warehouse->id,
            'erp_supplier_id' => ($supplier ?? $this->supplier)->id,
            'qty_on_hand' => $qty,
        ]);
    }

    private function onHand(?ErpSupplier $supplier = null): float
    {
        return (float) GoodsIssueStock::row($this->cable->id, $this->warehouse->id, ($supplier ?? $this->supplier)->id)->value('qty_on_hand');
    }

    private function payload(float $qty, array $overrides = [], ?ErpSupplier $supplier = null): array
    {
        return array_merge([
            'date' => now()->toDateString(),
            'erp_warehouse_id' => $this->warehouse->id,
            'work_item_id' => $this->wid->id,
            'location' => 'Site A - Bekasi Timur',
            'location_note' => 'Jl. Raya Bekasi KM 20',
            'receiver_name' => 'Budi Teknisi',
            'items' => [['stock_key' => $this->cable->id.':'.($supplier ?? $this->supplier)->id, 'qty' => $qty]],
        ], $overrides);
    }

    private function issue(float $qty, ?ErpSupplier $supplier = null): ErpGoodsIssue
    {
        $this->actingInProject($this->staff)->post(route('erp.goods-issues.store'), $this->payload($qty, [], $supplier))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        return ErpGoodsIssue::latest('id')->firstOrFail();
    }

    public function test_cable_goes_out_to_a_site_and_the_leftover_comes_back(): void
    {
        $this->stock(2000);
        $this->actingInProject($this->staff)->get(route('erp.goods-issues.create'))->assertOk()->assertSee('Kabel ADSS');

        $issue = $this->issue(2000);
        $this->assertSame('Recorded', $issue->status);
        $this->assertStringStartsWith('BK-'.now()->format('Y-m').'-00001', $issue->issue_no);
        $this->assertSame(2000.0, $this->onHand(), 'recorded does not move stock yet');

        // staff records, the head verifies
        $this->actingInProject($this->staff)->post(route('erp.goods-issues.verify', $issue))->assertForbidden();
        $this->actingInProject($this->head)->post(route('erp.goods-issues.verify', $issue))->assertSessionHas('success');
        $this->assertSame('Issued', $issue->fresh()->status);
        $this->assertSame(0.0, $this->onHand());

        // 500 m comes back
        $item = $issue->items()->sole();
        $this->actingInProject($this->staff)->post(route('erp.goods-returns.store', $issue), [
            'date' => now()->toDateString(), 'returned_by' => 'Budi Teknisi',
            'items' => [['issue_item_id' => $item->id, 'qty' => 500]],
        ])->assertSessionHas('success');
        $return = ErpGoodsReturn::sole();
        $this->assertSame(0.0, $this->onHand(), 'recorded return does not move stock yet');

        $this->actingInProject($this->head)->post(route('erp.goods-returns.verify', $return))->assertSessionHas('success');
        $this->assertSame(500.0, $this->onHand());

        // used at the site = 1.500, also on the WID page
        $this->actingInProject($this->staff)->get(route('erp.goods-issues.show', $issue))->assertOk()
            ->assertSee('Site A - Bekasi Timur')->assertSee('1.500');
        $this->actingInProject($this->makeUser('superadmin'))->get(route('erp.work-items.show', $this->wid))->assertOk()
            ->assertSee('Material Gudang')->assertSee($issue->issue_no)->assertSee('1.500');

        // erp:sync-stocks rebuilds from GRs and then replays these documents
        ErpStock::query()->update(['qty_on_hand' => 2000]);
        GoodsIssueStock::replay();
        $this->assertSame(500.0, $this->onHand());

        // a verified issue cannot be deleted
        $this->actingInProject($this->head)->delete(route('erp.goods-issues.destroy', $issue))->assertSessionHas('error');
        $this->actingInProject($this->head)->delete(route('erp.goods-returns.destroy', $return))->assertSessionHas('error');
    }

    public function test_cannot_take_more_than_the_stock_row_has_left(): void
    {
        $this->stock(10);

        $this->actingInProject($this->staff)->post(route('erp.goods-issues.store'), $this->payload(11))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tinggal 10'));

        // a recorded issue already holds 8 of the 10
        $first = $this->issue(8);
        $this->actingInProject($this->staff)->post(route('erp.goods-issues.store'), $this->payload(3))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tinggal 2'));
        $this->issue(2);

        // stock dropped before verification: refused, nothing moves
        ErpStock::query()->update(['qty_on_hand' => 5]);
        $this->actingInProject($this->head)->post(route('erp.goods-issues.verify', $first))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak cukup'));
        $this->assertSame('Recorded', $first->fresh()->status);
        $this->assertSame(5.0, $this->onHand());

        // a recorded issue can be deleted (head only)
        $this->actingInProject($this->staff)->delete(route('erp.goods-issues.destroy', $first))->assertForbidden();
        $this->actingInProject($this->head)->delete(route('erp.goods-issues.destroy', $first))->assertSessionHas('success');
        $this->assertNull($first->fresh());
    }

    public function test_each_supplier_row_is_taken_and_refilled_on_its_own(): void
    {
        $other = ErpSupplier::create(['supplier_code' => 'SUP-B', 'name' => 'PT Supplier B']);
        $this->stock(100);
        $this->stock(50, $other);

        $issue = $this->issue(30, $other);
        $this->actingInProject($this->head)->post(route('erp.goods-issues.verify', $issue));
        $this->assertSame(100.0, $this->onHand());
        $this->assertSame(20.0, $this->onHand($other));

        $item = $issue->items()->sole();
        $this->actingInProject($this->staff)->post(route('erp.goods-returns.store', $issue), [
            'date' => now()->toDateString(), 'returned_by' => 'Budi',
            'items' => [['issue_item_id' => $item->id, 'qty' => 10]],
        ]);
        $this->actingInProject($this->head)->post(route('erp.goods-returns.verify', ErpGoodsReturn::sole()));
        $this->assertSame(30.0, $this->onHand($other));
        $this->assertSame(100.0, $this->onHand());
    }

    public function test_returns_cannot_exceed_what_went_out_and_need_a_verified_issue(): void
    {
        $this->stock(100);
        $issue = $this->issue(40);
        $item = $issue->items()->sole();
        $back = fn ($qty) => $this->actingInProject($this->staff)->post(route('erp.goods-returns.store', $issue), [
            'date' => now()->toDateString(), 'returned_by' => 'Budi', 'items' => [['issue_item_id' => $item->id, 'qty' => $qty]],
        ]);

        $back(5)->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah diverifikasi'));
        $this->actingInProject($this->head)->post(route('erp.goods-issues.verify', $issue));

        $back(41)->assertSessionHas('error', fn ($m) => str_contains($m, 'melebihi'));
        $back(30)->assertSessionHas('success');
        // the recorded 30 already counts
        $back(11)->assertSessionHas('error', fn ($m) => str_contains($m, 'melebihi'));
        $back(0)->assertSessionHas('error');
        $back(10)->assertSessionHas('success');
        $this->assertSame(2, ErpGoodsReturn::count());
    }

    public function test_location_and_wid_are_required_and_others_cannot_open_it(): void
    {
        $this->stock(10);
        $this->actingInProject($this->staff)->post(route('erp.goods-issues.store'), $this->payload(1, ['location' => '', 'work_item_id' => null]))
            ->assertSessionHasErrors(['location', 'work_item_id']);

        $this->issue(1);
        $this->actingInProject($this->staff)->get(route('erp.goods-issues.index'))->assertOk()->assertSee('Site A - Bekasi Timur');
        $this->actingInProject($this->staff)->get(route('erp.goods-issues.index', ['q' => 'Surabaya']))->assertOk()->assertDontSee('Site A - Bekasi Timur');

        $outsider = $this->makeUser('staff');
        $this->actingInProject($outsider)->get(route('erp.goods-issues.index'))->assertForbidden();
        $this->actingInProject($outsider)->post(route('erp.goods-issues.store'), $this->payload(1))->assertForbidden();
    }
}
