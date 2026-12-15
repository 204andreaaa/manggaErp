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
            ->assertSee('Approve Retur')->assertSee('supplier mengirim barang pengganti lewat GR baru.');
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
        $this->assertEquals(3, $poItem->remaining_qty, 'the replacement can come on a new GR');
        $this->assertEquals(10, $poItem->qty, 'replace keeps the PO qty');
        $this->assertFalse((bool) $this->po->fresh()->gr);

        $this->get(route('erp.goods-receipts.show', $this->gr))->assertOk()->assertSee('bersih 7,00');
        $this->get(route('erp.supplier-returns.index'))->assertOk()->assertSee($return->return_no);

        // replacement arrives
        $this->post(route('erp.goods-receipts.store', $this->po), [
            'date' => now()->toDateString(), 'supplier_do_no' => 'SJ-2',
            'items' => [['po_item_id' => $poItem->id, 'delivered_qty' => 3, 'received_qty' => 3]],
        ])->assertSessionHasNoErrors();
        $this->post(route('erp.goods-receipts.receive', ErpGoodsReceipt::latest('id')->first()))->assertSessionHas('success');
        $this->assertEquals(10, ErpStock::sole()->qty_on_hand);
        $this->assertTrue((bool) $this->po->fresh()->gr);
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
