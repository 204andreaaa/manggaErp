<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpApprovalConfig;
use App\Models\Erp\ErpGoodsReceipt;
use App\Models\Erp\ErpPaymentAdvice;
use App\Models\Erp\ErpPaymentAdviceDetail;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpStock;
use App\Models\Erp\ErpSupplierCredit;
use App\Models\Erp\ErpSupplierReturn;
use App\Models\User;

/**
 * Retur ke Supplier: made from a received GR, one approval, then stock out and the PO
 * line's received qty down; "Kurangi PO" also lowers the PO (revision, termins, credit).
 */
class SupplierReturnTest extends PurchaseOrderTestCase
{
    private ErpPurchaseOrder $po;

    private ErpGoodsReceipt $gr;

    private User $logistik;

    private User $headLogistic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeProduct('PRD-SEMEN', 'Semen 50kg');
        $rf = $this->makeApprovedRf([['name' => 'Semen 50kg', 'code' => 'PRD-SEMEN', 'qty' => 10, 'unit_cost' => 100_000]]);
        $this->po = $this->makeApprovedPo($rf);
        $this->logistik = $this->makeUser('logistik');
        $this->headLogistic = $this->makeUser('head_logistic');

        $this->actingInProject($this->headLogistic)->post(route('erp.goods-receipts.store', $this->po), [
            'date' => now()->toDateString(), 'supplier_do_no' => 'SJ-1',
            'items' => [['po_item_id' => $this->po->items[0]->id, 'delivered_qty' => 10, 'received_qty' => 10]],
        ])->assertSessionHasNoErrors();
        $this->gr = ErpGoodsReceipt::latest('id')->firstOrFail();
        $this->post(route('erp.goods-receipts.receive', $this->gr))->assertSessionHas('success');
        $this->assertEquals(10, ErpStock::sole()->qty_on_hand);
    }

    private function recordReturn(User $user, float $qty, string $followUp = 'replace')
    {
        return $this->actingInProject($user)->post(route('erp.supplier-returns.store', $this->gr), [
            'date' => now()->toDateString(), 'reason' => 'Rusak', 'follow_up' => $followUp, 'notes' => 'sobek',
            'items' => [['gr_item_id' => $this->gr->items()->first()->id, 'qty' => $qty]],
        ]);
    }

    public function test_replace_return_takes_stock_out_and_reopens_the_receipt(): void
    {
        $this->actingInProject($this->logistik)->get(route('erp.goods-receipts.show', $this->gr))->assertOk()
            ->assertSee(route('erp.supplier-returns.create', $this->gr), false);
        $this->get(route('erp.supplier-returns.create', $this->gr))->assertOk()->assertSee('Semen 50kg');

        $this->recordReturn($this->logistik, 11)->assertSessionHasErrors(['items.0.qty' => 'Semen 50kg maksimal bisa diretur 10.']);
        $this->recordReturn($this->logistik, 3)->assertSessionHasNoErrors()->assertRedirect();
        $return = ErpSupplierReturn::sole();
        $this->assertSame('Recorded', $return->status);
        $this->assertMatchesRegularExpression('/^RS-\d{4}-\d{2}-00001$/', $return->return_no);
        $this->assertEquals(10, ErpStock::sole()->qty_on_hand, 'stock moves only after approval');
        // the page the save redirects to opens (it had a Blade error), for the recorder and the approver
        $this->get(route('erp.supplier-returns.show', $return))->assertOk()->assertSee($return->return_no)->assertDontSee('Approve Retur');
        $this->actingInProject($this->headLogistic)->get(route('erp.supplier-returns.show', $return))->assertOk()
            ->assertSee('Approve Retur')->assertSee('barang pengganti dari supplier dicatat di GR asal');
        $this->actingInProject($this->logistik);
        // a second return cannot take more than what is left (pending returns count)
        $this->recordReturn($this->logistik, 8)->assertSessionHasErrors('items.0.qty');

        // staff (no approve) cannot approve; head of logistic can
        $this->actingInProject($this->logistik)->post(route('erp.supplier-returns.approve', $return))->assertSessionHas('error');
        $this->actingInProject($this->headLogistic)->post(route('erp.supplier-returns.approve', $return))->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('Returned', $return->fresh()->status);
        $this->assertEquals(7, ErpStock::sole()->qty_on_hand);
        $poItem = $this->po->items()->first();
        $this->assertEquals(7, $poItem->net_received_qty);
        $this->assertEquals(3, $poItem->remaining_qty, 'the replacement is still to come');
        $this->assertEquals(10, $poItem->qty, 'replace keeps the PO qty');
        $this->assertFalse((bool) $this->po->fresh()->gr);

        $this->get(route('erp.goods-receipts.show', $this->gr))->assertOk()->assertSee('bersih 7,00')
            ->assertSee('Retur &amp; Barang Pengganti', false)->assertSee('Catat Barang Pengganti');
        $this->get(route('erp.supplier-returns.index'))->assertOk()->assertSee($return->return_no);
        $this->get(route('erp.supplier-returns.show', $return))->assertOk()->assertSee('Barang pengganti belum lengkap.');

        // the GR form of the PO takes the replacement too (it goes into the original GR); no more than owed
        $this->actingInProject($this->logistik)->get(route('erp.purchase-orders.show', $this->po))->assertOk()->assertSee('New Goods Receipt');
        $this->get(route('erp.goods-receipts.create', $this->po))->assertOk()->assertSee('Pengganti Ditunggu')->assertSee('max="3"', false);
        $this->post(route('erp.goods-receipts.store', $this->po), [
            'date' => now()->toDateString(), 'supplier_do_no' => 'SJ-2',
            'items' => [['po_item_id' => $poItem->id, 'delivered_qty' => 4, 'received_qty' => 4]],
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'melebihi sisa PO (3 (0 belum pernah dikirim + 3 pengganti retur))'));
        $this->assertSame(1, ErpGoodsReceipt::count());

        // more than owed is refused; part of it may come first
        $replace = fn (float $qty, string $sj) => $this->post(route('erp.supplier-returns.replacement', $return), [
            'date' => now()->toDateString(), 'supplier_do_no' => $sj, 'items' => [['po_item_id' => $poItem->id, 'qty' => $qty]],
        ]);
        $replace(4, 'SJ-2')->assertSessionHasErrors(['items.0.qty' => 'Semen 50kg pengganti maksimal 3.']);
        $replace(2, 'SJ-2')->assertSessionHasNoErrors()->assertRedirect(route('erp.goods-receipts.show', $this->gr));
        $first = ErpGoodsReceipt::where('erp_supplier_return_id', $return->id)->sole();
        $this->assertSame($this->gr->id, (int) $first->parent_gr_id);
        $this->assertSame('Recorded', $first->status);
        $this->assertSame('SJ-2', $first->supplier_do_no);
        $this->assertEquals(7, ErpStock::sole()->qty_on_hand, 'stock waits for Terima Barang');

        // staff cannot receive it; the head of logistic does, from the original GR page
        $this->get(route('erp.goods-receipts.show', $this->gr))->assertOk()->assertSee($first->do_no)->assertSee('Menunggu Terima Barang')
            ->assertSee('Pengganti dicatat 2,00 / 3,00');
        $this->post(route('erp.goods-receipts.receive', $first))->assertForbidden();
        $this->actingInProject($this->headLogistic)->from(route('erp.goods-receipts.show', $this->gr))
            ->post(route('erp.goods-receipts.receive', $first))->assertRedirect(route('erp.goods-receipts.show', $this->gr));
        $this->assertEquals(9, ErpStock::sole()->qty_on_hand);
        $this->get(route('erp.goods-receipts.show', $this->gr))->assertOk()->assertSee('pengganti 2,00')->assertSee('bersih 9,00');

        // the rest arrives later, recorded through the PO's GR form: all of it is replacement
        $this->actingInProject($this->logistik)->post(route('erp.goods-receipts.store', $this->po), [
            'date' => now()->toDateString(), 'supplier_do_no' => 'SJ-3',
            'items' => [['po_item_id' => $poItem->id, 'delivered_qty' => 1, 'received_qty' => 1]],
        ])->assertRedirect(route('erp.goods-receipts.show', $this->gr))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Semua barang yang datang adalah barang pengganti retur'));
        $this->assertSame($this->gr->id, (int) ErpGoodsReceipt::latest('id')->first()->parent_gr_id);
        $this->actingInProject($this->headLogistic)->post(route('erp.goods-receipts.receive', ErpGoodsReceipt::latest('id')->first()))->assertSessionHas('success');
        $this->assertEquals(10, ErpStock::sole()->qty_on_hand);
        $this->assertTrue((bool) $this->po->fresh()->gr);
        $this->assertEquals(0, $poItem->fresh()->remaining_qty);
        $replace(1, 'SJ-4')->assertSessionHas('error');
        $this->get(route('erp.supplier-returns.show', $return))->assertOk()->assertSee('Barang pengganti sudah dicatat.');

        // the PO lists the replacement receipts under the original GR
        $this->get(route('erp.purchase-orders.show', $this->po))->assertOk()
            ->assertSeeInOrder([$this->gr->do_no, $first->do_no, 'Pengganti retur '.$return->return_no])
            ->assertSee('href="'.route('erp.goods-receipts.show', $first).'"', false)->assertDontSee('>View</a>', false);

        // received replacement goods are returned from the original GR too: 10 received + 3 replaced - 3 returned
        $this->actingInProject($this->logistik)->get(route('erp.supplier-returns.create', $this->gr))->assertOk()->assertSee('+ 3 pengganti');
        $this->get(route('erp.goods-receipts.show', $first))->assertOk()
            ->assertDontSee(route('erp.supplier-returns.create', $first), false)->assertSee('buat returnya dari GR asal');
        $this->from(route('erp.goods-receipts.show', $first))->get(route('erp.supplier-returns.create', $first))
            ->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'GR asal'));
        $this->recordReturn($this->logistik, 11)->assertSessionHasErrors(['items.0.qty' => 'Semen 50kg maksimal bisa diretur 10.']);
        $this->recordReturn($this->logistik, 10, 'reduce_po')->assertSessionHasNoErrors();
        $this->actingInProject($this->headLogistic)->post(route('erp.supplier-returns.approve', ErpSupplierReturn::latest('id')->first()))->assertSessionHas('success');
        $this->assertEquals(0, ErpStock::sole()->qty_on_hand);
    }

    public function test_a_delivery_with_replacement_and_new_goods_fills_the_replacement_first(): void
    {
        $poItem = $this->po->items()->first();
        $poItem->update(['qty' => 15]); // 10 received, 5 never delivered
        $this->recordReturn($this->logistik, 3)->assertSessionHasNoErrors();
        $this->actingInProject($this->headLogistic)->post(route('erp.supplier-returns.approve', $return = ErpSupplierReturn::sole()))->assertSessionHas('success');
        $this->assertEquals(8, $poItem->fresh()->remaining_qty);

        $this->actingInProject($this->logistik)->get(route('erp.goods-receipts.create', $this->po))->assertOk()
            ->assertSee('max="8"', false)->assertSee('Pengganti Ditunggu')->assertSee('diisi duluan, masuk ke GR asal');
        $store = fn (float $qty, string $sj) => $this->post(route('erp.goods-receipts.store', $this->po), [
            'date' => now()->toDateString(), 'supplier_do_no' => $sj,
            'items' => [['po_item_id' => $poItem->id, 'delivered_qty' => $qty, 'received_qty' => $qty]],
        ]);
        $store(9, 'SJ-X')->assertSessionHas('error', fn ($m) => str_contains($m, '(8 (5 belum pernah dikirim + 3 pengganti retur))'));

        // 2 arrive: all of them are replacement (owed 3), no new GR in the PO list
        $store(2, 'SJ-A')->assertRedirect(route('erp.goods-receipts.show', $this->gr));
        $this->assertSame(1, ErpGoodsReceipt::whereNull('parent_gr_id')->count());
        $this->assertEquals(2, ErpGoodsReceipt::where('erp_supplier_return_id', $return->id)->sole()->items()->sum('received_qty'));

        // 6 arrive on one surat jalan: 1 replacement (the rest owed) + 5 new goods
        $res = $store(6, 'SJ-B');
        $new = ErpGoodsReceipt::whereNull('parent_gr_id')->latest('id')->first();
        $this->assertNotSame($this->gr->id, $new->id);
        $res->assertRedirect(route('erp.goods-receipts.show', $new))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Sebagian dicatat sebagai barang pengganti'));
        $this->assertEquals(5, $new->items()->sum('received_qty'));
        $replacementB = ErpGoodsReceipt::where('erp_supplier_return_id', $return->id)->where('supplier_do_no', 'SJ-B')->sole();
        $this->assertEquals(1, $replacementB->items()->sum('received_qty'));
        $this->assertSame($this->gr->id, (int) $replacementB->parent_gr_id);
        $this->assertSame([], \App\Services\SupplierReturns::replacementOwed($return->fresh()));

        // all received: 10 - 3 + 2 + 1 + 5 = 15 on hand, PO complete
        $this->actingInProject($this->headLogistic);
        foreach (ErpGoodsReceipt::where('status', 'Recorded')->get() as $gr) {
            $this->post(route('erp.goods-receipts.receive', $gr))->assertSessionHas('success');
        }
        $this->assertEquals(15, ErpStock::sole()->qty_on_hand);
        $this->assertTrue((bool) $this->po->fresh()->gr);

        // the termin page lists the replacement receipts under the original GR and the PO qty net of returns
        $pa = ErpPaymentAdvice::create(['supplier_invoice_no' => 'SI-9', 'erp_purchase_order_id' => $this->po->id, 'supplier_id' => $this->po->supplier_id,
            'invoice_no' => 'INV-9', 'total_invoice_amount' => 1, 'total_invoice_amount_with_tax' => 1, 'outstanding' => 1, 'status' => 'Draft', 'approval_status' => 'Draft']);
        $detail = ErpPaymentAdviceDetail::create(['supplier_detail_no' => 'SID-9', 'erp_payment_advice_id' => $pa->id, 'erp_purchase_order_id' => $this->po->id,
            'payment_amount' => 1, 'payment_amount_with_tax' => 1, 'payment_type' => '100%', 'approval_status' => 'Draft']);
        $this->actingInProject($this->makeUser('finance'))->get(route('erp.payment-advice-details.show', $detail))->assertOk()
            ->assertSeeInOrder([$this->gr->do_no, $replacementB->do_no, 'Pengganti retur '.$return->return_no, $new->do_no]);
    }

    public function test_returns_replaced_before_replacement_receipts_existed_owe_nothing(): void
    {
        $this->recordReturn($this->logistik, 3)->assertSessionHasNoErrors();
        $this->actingInProject($this->headLogistic)->post(route('erp.supplier-returns.approve', $return = ErpSupplierReturn::sole()))->assertSessionHas('success');
        $return->update(['replacement_legacy' => true]); // what the migration sets on older returns

        $this->actingInProject($this->logistik)->get(route('erp.goods-receipts.show', $this->gr))->assertOk()
            ->assertSee('Pengganti diterima lewat GR biasa')->assertDontSee('replacementModal');
        $this->post(route('erp.supplier-returns.replacement', $return), [
            'date' => now()->toDateString(), 'items' => [['po_item_id' => $this->po->items()->first()->id, 'qty' => 3]],
        ])->assertSessionHas('error');
        $this->post(route('erp.goods-receipts.store', $this->po), [
            'date' => now()->toDateString(),
            'items' => [['po_item_id' => $this->po->items()->first()->id, 'delivered_qty' => 3, 'received_qty' => 3]],
        ])->assertSessionHasNoErrors();
    }

    public function test_replacement_needs_goods_receipt_permission(): void
    {
        $this->recordReturn($this->logistik, 3)->assertSessionHasNoErrors();
        $this->actingInProject($this->headLogistic)->post(route('erp.supplier-returns.approve', $return = ErpSupplierReturn::sole()))->assertSessionHas('success');

        $this->actingInProject($this->makeUser('finance'))->post(route('erp.supplier-returns.replacement', $return), [
            'date' => now()->toDateString(), 'items' => [['po_item_id' => $this->po->items()->first()->id, 'qty' => 3]],
        ])->assertForbidden();
        $this->assertSame(1, ErpGoodsReceipt::count());
    }

    public function test_reduce_po_return_lowers_the_po_and_turns_over_payment_into_supplier_credit(): void
    {
        // the whole 1.000.000 is already paid
        $pa = ErpPaymentAdvice::create(['supplier_invoice_no' => 'SI-1', 'erp_purchase_order_id' => $this->po->id, 'supplier_id' => $this->po->supplier_id,
            'invoice_no' => 'INV-1', 'total_invoice_amount' => 1_000_000, 'total_invoice_amount_with_tax' => 1_000_000, 'outstanding' => 0,
            'status' => 'Approved', 'approval_status' => 'Approved', 'payment_closed' => true]);
        ErpPaymentAdviceDetail::create(['supplier_detail_no' => 'SID-1', 'erp_payment_advice_id' => $pa->id, 'erp_purchase_order_id' => $this->po->id,
            'payment_amount' => 1_000_000, 'payment_amount_with_tax' => 1_000_000, 'payment_type' => '100%', 'approval_status' => 'Approved', 'date_paid' => now()]);

        $this->recordReturn($this->logistik, 4, 'reduce_po')->assertSessionHasNoErrors();
        $this->actingInProject($this->headLogistic)->post(route('erp.supplier-returns.approve', ErpSupplierReturn::sole()))->assertSessionHas('success');

        $po = $this->po->fresh();
        $this->assertEquals(6, $po->items()->first()->qty);
        $this->assertEquals(600_000, $po->total_po_amount_with_tax);
        $this->assertSame(1, $po->revision_no);
        $this->assertSame('Retur '.ErpSupplierReturn::sole()->return_no, $po->revisions()->first()->changes['source']);
        $this->assertEquals(6, ErpStock::sole()->qty_on_hand);
        $this->assertTrue((bool) $po->gr, 'received 6 of 6');

        $credit = ErpSupplierCredit::sole();
        $this->assertEquals(400_000, $credit->amount);
        $this->assertEquals(400_000, $credit->remaining);
        $this->assertSame('Open', $credit->status);
        $this->assertEquals($po->supplier_id, $credit->supplier_id);
    }

    public function test_configured_approver_and_stock_check(): void
    {
        $chosen = $this->makeUser('general_affair');
        ErpApprovalConfig::create(['record_type' => 'supplier_return_approval', 'level' => 1, 'name' => 'Approval Retur', 'user_id' => $chosen->id]);
        $this->recordReturn($this->logistik, 2)->assertSessionHasNoErrors();
        $return = ErpSupplierReturn::sole();

        $this->actingInProject($this->headLogistic)->post(route('erp.supplier-returns.approve', $return))
            ->assertSessionHas('error', 'Hanya '.$chosen->name.' atau Superadmin yang bisa approve retur.');

        // the goods already left the warehouse: approval is refused
        ErpStock::sole()->update(['qty_on_hand' => 1]);
        $this->actingInProject($chosen)->post(route('erp.supplier-returns.approve', $return))->assertSessionHasErrors('items');
        $this->assertSame('Recorded', $return->fresh()->status);

        ErpStock::sole()->update(['qty_on_hand' => 10]);
        $this->actingInProject($chosen)->post(route('erp.supplier-returns.reject', $return), ['note' => 'barang bagus'])->assertSessionHas('success');
        $this->assertSame('Rejected', $return->fresh()->status);
        $this->assertEquals(10, ErpStock::sole()->qty_on_hand);
    }
}
