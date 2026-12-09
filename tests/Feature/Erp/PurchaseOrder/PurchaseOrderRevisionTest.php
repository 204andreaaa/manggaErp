<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpApproval;
use App\Models\Erp\ErpGoodsReceipt;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\RequestForm;
use App\Models\User;

/**
 * Editing a PO after it went to approval (a revision): qty / price / PPN% / lines can change,
 * the total decides whether a new approval round is needed, termins follow the new total,
 * and received goods / paid termins set limits.
 */
class PurchaseOrderRevisionTest extends PurchaseOrderTestCase
{
    private User $buyer;

    private User $admin;

    private User $approver1;

    private User $approver2;

    private RequestForm $rf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeWorkItem(100_000_000);
        $this->buyer = $this->makeUser('procurement');
        $this->admin = $this->makeUser('superadmin');
        $this->approver1 = $this->makeUser('head_procurement');
        $this->approver2 = $this->makeUser('ceo');
        $this->poLevel(1, $this->approver1);
        $this->poLevel(2, $this->approver2);
        $this->rf = $this->makeApprovedRf([
            ['name' => 'Pipa PVC', 'qty' => 10, 'unit_cost' => 100_000, 'wid' => 'WID-001'],
            ['name' => 'Lem Pipa', 'qty' => 5, 'unit_cost' => 20_000, 'wid' => 'WID-001'],
        ]);
    }

    /** Lines as the edit form posts them. */
    private function line(int $i, float $qty, float $cost, float $pct = 0): array
    {
        return ['request_form_item_id' => $this->rf->items[$i]->id, 'qty' => $qty, 'unit_cost' => $cost, 'tax_percent' => $pct, 'remarks' => null];
    }

    private function edit(ErpPurchaseOrder $po, array $lines)
    {
        return $this->actingInProject($this->buyer)->put(route('erp.purchase-orders.update', $po), [
            'supplier_id' => $this->supplier->id, 'erp_warehouse_id' => $this->warehouse->id,
            'date' => now()->toDateString(), 'payment_method' => 'Cash', 'items' => $lines,
        ]);
    }

    private function approveAll(ErpPurchaseOrder $po): void
    {
        $this->actingInProject($this->approver1)->post(route('erp.purchase-orders.approve', $po))->assertSessionHas('success');
        $this->actingInProject($this->approver2)->post(route('erp.purchase-orders.approve', $po))->assertSessionHas('success');
    }

    /** Approved PO: Pipa 10 x 100.000 + Lem 5 x 20.000 = 1.100.000, two termins 30% / 70%. */
    private function approvedPo(): ErpPurchaseOrder
    {
        \App\Models\Erp\ErpPaymentTerm::create(['name' => 'DP 30', 'is_active' => true, 'term_schedule' => [['name' => 'DP', 'percentage' => 30], ['name' => 'Pelunasan', 'percentage' => 70]]]);
        $po = $this->createPoViaHttp($this->buyer, $this->rf, ['payment_terms' => 'DP 30']);
        $this->actingInProject($this->buyer)->post(route('erp.purchase-orders.submit', $po))->assertSessionHas('success');
        $this->approveAll($po);
        $po = $po->fresh();
        $this->assertSame('Approved', $po->status);
        $this->assertEquals(1_100_000, $po->approved_total);

        return $po;
    }

    private function termins(ErpPurchaseOrder $po)
    {
        return $po->paymentAdvices()->first()->details()->where('approval_status', '!=', 'Cancelled')->orderBy('id')->get();
    }

    public function test_ppn_is_a_percentage_per_line(): void
    {
        $po = $this->createPoViaHttp($this->buyer, $this->rf, [], [$this->line(0, 10, 100_000, 11), $this->line(1, 5, 20_000, 0)]);
        $po->load('items');
        $this->assertEquals(110_000, $po->items[0]->tax);
        $this->assertEquals(11, $po->items[0]->tax_percent);
        $this->assertEquals(0, $po->items[1]->tax);
        $this->assertEquals(1_100_000, $po->total_po_amount);
        $this->assertEquals(110_000, $po->tax);
        $this->assertEquals(1_210_000, $po->total_po_amount_with_tax);

        // the qty may go above the RF / PR qty
        $this->edit($po, [$this->line(0, 12, 100_000, 11), $this->line(1, 5, 20_000, 0)])->assertSessionHasNoErrors();
        $this->assertEquals(12, $po->fresh()->items()->where('request_form_item_id', $this->rf->items[0]->id)->value('qty'));
        $this->assertEquals(132_000, $po->fresh()->tax);
    }

    public function test_lowering_an_approved_po_keeps_it_approved_and_respreads_the_termins(): void
    {
        $po = $this->approvedPo();
        $this->assertEquals([330_000, 770_000], $this->termins($po)->pluck('payment_amount_with_tax')->map(fn ($v) => (float) $v)->all());
        $rounds = $po->latestApprovalRound();

        // Lem taken off, Pipa cheaper: 10 x 90.000 = 900.000
        $this->edit($po, [$this->line(0, 10, 90_000)])->assertSessionHasNoErrors()->assertSessionHas('success');

        $po = $po->fresh();
        $this->assertSame('Approved', $po->status);
        $this->assertSame(1, $po->revision_no);
        $this->assertSame($rounds, $po->latestApprovalRound(), 'no new approval round');
        $this->assertEquals(900_000, $po->total_po_amount_with_tax);
        $this->assertEquals(1_100_000, $po->approved_total, 'the basis stays the approved total');
        $this->assertEquals([270_000, 630_000], $this->termins($po)->pluck('payment_amount_with_tax')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(900_000, $po->paymentAdvices()->first()->total_invoice_amount_with_tax);
        $this->assertSame('Requested', $this->rf->items[1]->fresh()->status, 'the removed line can be ordered again');

        $rev = $po->revisions()->first();
        $this->assertFalse($rev->needs_reapproval);
        $this->assertSame('Lem Pipa', $rev->changes['removed'][0]['name']);
        $this->assertEquals(90_000, $rev->changes['changed'][0]['after']['unit_cost']);

        // add Lem back: 900.000 + 100.000 = 1.000.000, still under the approved 1.100.000
        $this->edit($po, [$this->line(0, 10, 90_000), $this->line(1, 5, 20_000)])->assertSessionHasNoErrors();
        $po = $po->fresh();
        $this->assertSame('Approved', $po->status);
        $this->assertSame(2, $po->revision_no);
        $this->assertSame('Ordered', $this->rf->items[1]->fresh()->status);

        $this->actingInProject($this->buyer)->get(route('erp.purchase-orders.show', $po))->assertOk()
            ->assertSee('Rev 2')->assertSee('Riwayat Revisi PO');
        $this->get(route('erp.purchase-orders.print', $po))->assertOk()->assertSee('(Rev 2)', false);
    }

    public function test_raising_an_approved_po_starts_a_new_round_and_keeps_the_old_one(): void
    {
        $po = $this->approvedPo();
        $termin = $this->termins($po)->first();

        // Pipa 12 x 100.000 + Lem 100.000 = 1.300.000 > 1.100.000
        $this->actingInProject($this->buyer)->get(route('erp.purchase-orders.edit', $po))->assertOk()->assertSee('Rev 1');
        $this->edit($po, [$this->line(0, 12, 100_000), $this->line(1, 5, 20_000)])->assertSessionHasNoErrors();

        $po = $po->fresh();
        $this->assertSame('Submitted', $po->status);
        $this->assertSame(2, $po->latestApprovalRound());
        $this->assertEquals(1_300_000, $po->submitted_total);
        $this->assertSame(3, ErpApproval::where('purchase_order_id', $po->id)->where('round', 1)->where('status', 'Approved')->count(), 'round 1 (submit + 2 levels) stays as history');
        $round2 = ErpApproval::where('purchase_order_id', $po->id)->where('round', 2)->orderBy('level')->get();
        $this->assertSame(['Approved', 'Pending', 'Waiting'], $round2->pluck('status')->all());
        $this->assertStringContainsString('Revisi Rev 1', $round2[0]->comments);
        $this->assertTrue($po->revisions()->first()->needs_reapproval);

        // while it waits, termins cannot be processed and no goods can be received
        $this->actingInProject($this->makeUser('finance'))
            ->post(route('erp.payment-advice-details.submit', $termin), ['invoice_no' => 'INV-1'])
            ->assertSessionHas('error', "PO {$po->po_no} sedang approval ulang (Rev 1). Termin baru bisa diproses setelah PO di-approve.");

        $this->approveAll($po);
        $po = $po->fresh();
        $this->assertSame('Approved', $po->status);
        $this->assertEquals(1_300_000, $po->approved_total);
        $this->assertEquals([390_000, 910_000], $this->termins($po)->pluck('payment_amount_with_tax')->map(fn ($v) => (float) $v)->all());
    }

    public function test_editing_a_submitted_po_continues_or_restarts_the_round(): void
    {
        $po = $this->createPoViaHttp($this->buyer, $this->rf);
        $this->actingInProject($this->buyer)->post(route('erp.purchase-orders.submit', $po));
        $this->actingInProject($this->approver1)->post(route('erp.purchase-orders.approve', $po))->assertSessionHas('success');

        // lower: level 1 stays approved, level 2 still pending
        $this->edit($this->fresh($po), [$this->line(0, 10, 95_000), $this->line(1, 5, 20_000)])->assertSessionHasNoErrors();
        $this->assertSame('Submitted', $po->fresh()->status);
        $this->assertSame(1, $po->fresh()->latestApprovalRound());
        $this->assertSame(['Approved', 'Approved', 'Pending'], ErpApproval::where('purchase_order_id', $po->id)->orderBy('level')->pluck('status')->all());

        // higher than submitted 1.100.000: back to level 1, round 1's open step is cancelled
        $this->edit($po, [$this->line(0, 11, 100_000), $this->line(1, 5, 20_000)])->assertSessionHasNoErrors();
        $po = $po->fresh();
        $this->assertSame(2, $po->latestApprovalRound());
        $this->assertSame(['Approved', 'Approved', 'Cancelled'], ErpApproval::where('purchase_order_id', $po->id)->where('round', 1)->orderBy('level')->pluck('status')->all());
        $this->assertSame(2, $po->revision_no);
    }

    public function test_received_goods_and_paid_termins_set_the_limits(): void
    {
        $po = $this->approvedPo();
        $pipa = $po->items()->where('request_form_item_id', $this->rf->items[0]->id)->first();

        $this->actingInProject($this->makeUser('head_logistic'))->post(route('erp.goods-receipts.store', $po), [
            'date' => now()->toDateString(), 'supplier_do_no' => 'SJ-1',
            'items' => [['po_item_id' => $pipa->id, 'delivered_qty' => 6, 'received_qty' => 6]],
        ])->assertSessionHasNoErrors();
        $this->post(route('erp.goods-receipts.receive', ErpGoodsReceipt::latest('id')->first()))->assertSessionHas('success');

        $this->edit($po, [$this->line(0, 5, 100_000), $this->line(1, 5, 20_000)])
            ->assertSessionHasErrors(['items.0.qty' => 'Qty Pipa PVC tidak boleh kurang dari yang sudah diterima (6). Kalau barangnya dikembalikan ke supplier, buat Retur dulu.']);
        $this->edit($po, [$this->line(1, 5, 20_000)])
            ->assertSessionHasErrors(['items' => 'Pipa PVC sudah diterima (GR) 6, jadi tidak bisa dihapus dari PO.']);
        $this->assertSame(0, (int) $po->fresh()->revision_no);

        // 6 received is fine
        $this->edit($po, [$this->line(0, 6, 100_000), $this->line(1, 5, 20_000)])->assertSessionHasNoErrors();
        $this->assertSame('Approved', $po->fresh()->status);

        // the DP termin (210.000 now) is paid; a total under it turns the difference into Saldo Supplier
        // and the open Pelunasan termin is cancelled
        $dp = $this->termins($po->fresh())->first();
        $this->assertEquals(210_000, $dp->payment_amount_with_tax);
        $dp->update(['approval_status' => 'Approved', 'date_paid' => now()]);
        $this->edit($po, [$this->line(0, 6, 10_000)])->assertSessionHasNoErrors();
        $this->assertEquals(60_000, $po->fresh()->total_po_amount_with_tax);
        $this->assertEquals(150_000, \App\Models\Erp\ErpSupplierCredit::where('erp_purchase_order_id', $po->id)->sum('amount'));
        $this->assertSame(['DP (30%)'], $this->termins($po->fresh())->pluck('payment_type')->all(), 'only the paid DP is left');
    }

    public function test_staff_cannot_edit_and_a_cancelled_po_cannot_be_edited(): void
    {
        $po = $this->createPoViaHttp($this->buyer, $this->rf);
        $this->actingInProject($this->makeUser('staff'));
        $this->get(route('erp.purchase-orders.edit', $po))->assertForbidden();
        $this->actingInProject($this->makeUser('staff'))->put(route('erp.purchase-orders.update', $po), ['items' => []])->assertForbidden();

        $this->actingInProject($this->admin)->post(route('erp.purchase-orders.cancel', $po->fresh()))->assertSessionHas('success');
        $this->actingInProject($this->buyer)->get(route('erp.purchase-orders.edit', $po))->assertRedirect(route('erp.purchase-orders.show', $po));
        $this->edit($po, [$this->line(0, 1, 1)])->assertSessionHas('error', 'PO berstatus Cancelled tidak dapat diedit.');
    }

    private function fresh(ErpPurchaseOrder $po): ErpPurchaseOrder
    {
        return $po->fresh();
    }
}
