<?php

namespace Tests\Feature\Erp\RequestForm;

use App\Models\Erp\ErpGoodsReceipt;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpSupplier;
use App\Models\Erp\ErpWarehouse;
use App\Models\Erp\PurchaseRequest;
use App\Models\Erp\RequestForm;
use App\Models\User;
use Tests\ErpTestCase;

/**
 * Unlocking an approved RF (revision): the approval history stays, the next submit is a new
 * round; a PR without PO is cancelled (history) and made again; an active PO stays, its lines
 * are protected and a second PR covers what the revision added.
 */
class RequestFormRevisionTest extends ErpTestCase
{
    use RequestFormFixtures;

    private User $approver;

    private User $requester;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->approver = $this->makeUser('manager');
        $this->approvalLevel(1, $this->approver);
        $this->requester = $this->makeUser('staff');
        $this->superadmin = $this->makeUser('superadmin');
    }

    private function approved(): RequestForm
    {
        $rf = $this->createRfViaHttp($this->requester);
        $this->submitRf($this->requester, $rf)->assertSessionHas('success');
        $this->approve($this->approver, $this->approvalAt($rf, 1))->assertSessionHas('success');

        return $rf->fresh('items');
    }

    private function unlock(RequestForm $rf, ?string $reason = 'tambah barang')
    {
        return $this->actingInProject($this->superadmin)->from(route('erp.request-form.show', $rf))
            ->post(route('erp.request-form.unlock', $rf), array_filter(['reason' => $reason]));
    }

    private function update(RequestForm $rf, array $items)
    {
        return $this->actingInProject($this->requester)->from(route('erp.request-form.edit', $rf))
            ->put(route('erp.request-form.update', $rf), $this->rfPayload('non_project', $items));
    }

    private function reapprove(RequestForm $rf): void
    {
        $this->submitRf($this->requester, $rf)->assertSessionHas('success');
        $this->approve($this->approver, $this->approvalAt($rf, 1))->assertSessionHas('success');
        $this->assertSame('Approved', $rf->fresh()->status);
    }

    private function makePr(RequestForm $rf, array $lines)
    {
        return $this->actingInProject($this->makeUser('logistik'))->from(route('erp.request-form.show', $rf))
            ->post(route('erp.purchase-requests.store', $rf), ['items' => collect($lines)->map(fn ($qty, $id) => [
                'request_form_item_id' => $id, 'pr_requested_qty' => $qty, 'required_qty' => $qty,
            ])->values()->all()]);
    }

    private function makePo(RequestForm $rf, float $qty): ErpPurchaseOrder
    {
        $po = ErpPurchaseOrder::create([
            'po_no' => 'PO-REV-'.$rf->id,
            'request_form_id' => $rf->id,
            'supplier_id' => ErpSupplier::create(['supplier_code' => 'SUP-REV', 'name' => 'PT Supplier'])->id,
            'erp_warehouse_id' => ErpWarehouse::create(['warehouse_code' => 'WH-REV', 'name' => 'Gudang', 'is_active' => true])->id,
            'date' => now()->toDateString(),
            'status' => 'Approved',
        ]);
        $line = $rf->items()->first();
        $po->items()->create(['request_form_item_id' => $line->id, 'qty' => $qty, 'unit_cost' => $line->unit_cost, 'tax' => 0, 'total_cost' => $qty * $line->unit_cost]);

        return $po;
    }

    public function test_unlock_keeps_the_approval_history_and_the_resubmit_is_a_new_round(): void
    {
        $rf = $this->approved();
        $line = $rf->items->first();

        $this->unlock($rf, null)->assertSessionHasErrors('reason');
        $this->unlock($rf)->assertSessionHas('success');

        $rf->refresh();
        $this->assertSame('Draft', $rf->status);
        $this->assertSame(1, $rf->approvals()->where('status', 'Approved')->count(), 'round 1 approval is kept');
        $revision = $rf->revisions()->sole();
        $this->assertSame(['Open', 1, 'Approved', 'tambah barang'], [$revision->status, $revision->revision_no, $revision->status_before, $revision->reason]);
        $this->assertEquals(50_000, $revision->before['total']);

        // the old "Draft with approvals" auto-fix leaves a reopened RF alone
        $this->actingInProject($this->requester)->get(route('erp.request-form.show', $rf))->assertOk()
            ->assertSee('Revisi 1')->assertSee('Ajukan Ulang')->assertSee('Riwayat Revisi RF');
        $this->assertSame('Draft', $rf->fresh()->status);

        $this->update($rf, [
            $this->itemPayload(['id' => $line->id, 'qty' => 8]),
            $this->itemPayload(['product_name' => 'Patch Cord', 'product_id_text' => 'PRD-0002', 'qty' => 2, 'unit_cost' => 5000]),
        ])->assertSessionHasNoErrors();

        $this->submitRf($this->requester, $rf)->assertSessionHas('success');
        $this->assertSame(2, $rf->latestApprovalRound());
        $this->assertSame('Pending', $this->approvalAt($rf, 1)->status);
        $this->approve($this->approver, $this->approvalAt($rf, 1))->assertSessionHas('success');

        $rf->refresh();
        $this->assertSame('Approved', $rf->status);
        $this->assertSame(2, $rf->approvals()->where('status', 'Approved')->count(), 'both rounds in the history');
        $revision->refresh();
        $this->assertSame('Approved', $revision->status);
        $this->assertNotNull($revision->approved_at);
        $this->assertEquals(90_000, $revision->after['total']);
        $this->assertSame('Patch Cord', $revision->changes['added'][0]['name']);
        $this->assertEquals(['before' => 5, 'after' => 8], $revision->changes['changed'][0]['fields']['qty']);
    }

    public function test_a_pr_without_po_is_cancelled_on_unlock_and_a_new_pr_is_made_after_approval(): void
    {
        $rf = $this->approved();
        $line = $rf->items->first();
        $this->makePr($rf, [$line->id => 5])->assertSessionHas('success');
        $oldPr = PurchaseRequest::sole();

        $this->unlock($rf)->assertSessionHas('success');
        $oldPr->refresh();
        $this->assertSame('Cancelled', $oldPr->status);
        $this->assertSame('RF di-unlock untuk Revisi 1', $oldPr->cancel_reason);
        $this->assertEquals(0, $line->fresh()->qty_fulfilled);

        // no PO from an RF under revision; a cancelled PR stays as history
        $this->actingInProject($this->makeUser('superadmin'))->from(route('erp.request-form.show', $rf))
            ->get(route('erp.purchase-orders.create', $rf))->assertSessionHas('error');
        $this->actingInProject($this->superadmin)->from(route('erp.request-form.show', $rf))
            ->delete(route('erp.purchase-requests.destroy', $oldPr))->assertSessionHas('error');
        // a line already on a PR is not deleted (that would delete the PR line with it)
        $this->update($rf, [$this->itemPayload(['product_name' => 'Lain'])])->assertSessionHasErrors('items');
        $this->assertTrue($line->fresh()->exists);

        $this->update($rf, [$this->itemPayload(['id' => $line->id, 'qty' => 6])])->assertSessionHasNoErrors();
        $this->reapprove($rf);

        $this->makePr($rf, [$line->id => 6])->assertSessionHas('success');
        $this->assertSame(1, PurchaseRequest::active()->count());
        $this->assertSame(2, PurchaseRequest::count());
        $this->assertFalse($rf->fresh()->needsPr());
    }

    public function test_an_active_po_stays_its_lines_are_protected_and_an_extra_pr_covers_the_addition(): void
    {
        $rf = $this->approved();
        $line = $rf->items->first();
        $this->makePr($rf, [$line->id => 5])->assertSessionHas('success');
        $this->makePo($rf, 5);

        $this->unlock($rf)->assertSessionHas('success');
        $this->assertSame(1, PurchaseRequest::active()->count(), 'the PR behind the PO stays');

        $this->update($rf, [$this->itemPayload(['id' => $line->id, 'qty' => 3])])
            ->assertSessionHasErrors(['items' => 'Qty Kabel FO 24 Core tidak boleh di bawah qty PO aktif (5). Revisi PO-nya dulu.']);
        $this->update($rf, [$this->itemPayload(['product_name' => 'Lain'])])->assertSessionHasErrors('items');

        $this->update($rf, [
            $this->itemPayload(['id' => $line->id, 'qty' => 7]),
            $this->itemPayload(['product_name' => 'Patch Cord', 'product_id_text' => 'PRD-0002', 'qty' => 2, 'unit_cost' => 5000]),
        ])->assertSessionHasNoErrors();
        $this->reapprove($rf);
        $newLine = $rf->items()->where('product_name', 'Patch Cord')->sole();

        $this->assertTrue($rf->fresh()->needsPr());
        $this->actingInProject($this->makeUser('logistik'))->get(route('erp.request-form.show', $rf))->assertOk()
            ->assertSee('PR tambahan dari revisi RF');
        // only what is not on a PR yet: 2 more of the first line, the new line
        $this->makePr($rf, [$line->id => 3, $newLine->id => 2])->assertSessionHas('error');
        $this->makePr($rf, [$line->id => 2, $newLine->id => 2])->assertSessionHas('success');
        $this->assertSame(2, PurchaseRequest::active()->count());
        $this->assertFalse($rf->fresh()->needsPr());

        // the new line can go on a new PO, or be added to the old PO through a PO revision
        $this->actingInProject($this->superadmin)->get(route('erp.purchase-orders.create', $rf))->assertOk()->assertSee('Patch Cord');
        $oldPo = ErpPurchaseOrder::sole();
        $this->actingInProject($this->superadmin)->get(route('erp.purchase-orders.edit', $oldPo))->assertOk()
            ->assertSee('value="'.$newLine->id.'"', false);
    }

    public function test_unlock_is_refused_once_a_po_has_goods_receipt(): void
    {
        $rf = $this->approved();
        $this->makePr($rf, [$rf->items->first()->id => 5])->assertSessionHas('success');
        $po = $this->makePo($rf, 5);
        ErpGoodsReceipt::create(['do_no' => 'GR-REV', 'erp_purchase_order_id' => $po->id, 'status' => 'Received']);

        $this->unlock($rf)->assertSessionHas('error', 'RF tidak bisa di-unlock karena PO '.$po->po_no
            .' sudah ada penerimaan barang (GR) atau pembayaran. Ubah lewat Revisi PO / Retur ke Supplier.');
        $this->assertSame('Approved', $rf->fresh()->status);
        $this->assertSame(0, $rf->revisions()->count());
    }
}
