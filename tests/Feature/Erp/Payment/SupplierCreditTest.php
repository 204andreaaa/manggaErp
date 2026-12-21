<?php

namespace Tests\Feature\Erp\Payment;

use App\Models\Erp\ErpPaymentAdvice;
use App\Models\Erp\ErpPaymentAdviceDetail;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpSupplierCredit;
use App\Models\User;
use Tests\Feature\Erp\PurchaseOrder\PurchaseOrderTestCase;

/** Saldo Supplier: created by an over-paid PO revision, closed by refund or by offsetting another termin. */
class SupplierCreditTest extends PurchaseOrderTestCase
{
    private User $buyer;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = $this->makeUser('procurement');
        $this->finance = $this->makeUser('finance');
    }

    /** Approved PO of 1.000.000 with one termin of $paid already paid and the rest open. */
    private function paidPo(float $paid): ErpPurchaseOrder
    {
        $rf = $this->makeApprovedRf([['name' => 'Kabel', 'qty' => 10, 'unit_cost' => 100_000]]);
        $po = $this->makeApprovedPo($rf);
        $po->update(['approved_total' => 1_000_000]);
        $pa = ErpPaymentAdvice::create(['supplier_invoice_no' => 'SI-'.$po->id, 'erp_purchase_order_id' => $po->id, 'supplier_id' => $po->supplier_id,
            'invoice_no' => 'INV', 'total_invoice_amount' => 1_000_000, 'total_invoice_amount_with_tax' => 1_000_000, 'outstanding' => 1_000_000,
            'status' => 'Draft', 'approval_status' => 'Draft', 'payment_closed' => false]);
        ErpPaymentAdviceDetail::create(['supplier_detail_no' => 'SID-A'.$po->id, 'erp_payment_advice_id' => $pa->id, 'erp_purchase_order_id' => $po->id,
            'payment_amount' => $paid, 'payment_amount_with_tax' => $paid, 'payment_type' => 'DP', 'approval_status' => 'Approved', 'date_paid' => now()]);
        ErpPaymentAdviceDetail::create(['supplier_detail_no' => 'SID-B'.$po->id, 'erp_payment_advice_id' => $pa->id, 'erp_purchase_order_id' => $po->id,
            'payment_amount' => 1_000_000 - $paid, 'payment_amount_with_tax' => 1_000_000 - $paid, 'payment_type' => 'Pelunasan', 'approval_status' => 'Draft']);

        return $po->fresh();
    }

    private function revise(ErpPurchaseOrder $po, float $unitCost)
    {
        return $this->actingInProject($this->buyer)->put(route('erp.purchase-orders.update', $po), [
            'supplier_id' => $po->supplier_id, 'erp_warehouse_id' => $this->warehouse->id, 'date' => now()->toDateString(), 'payment_method' => 'Cash',
            'items' => [['request_form_item_id' => $po->items[0]->request_form_item_id, 'qty' => 10, 'unit_cost' => $unitCost, 'tax_percent' => 0]],
        ]);
    }

    public function test_an_over_paid_revision_becomes_supplier_credit_and_can_be_refunded(): void
    {
        $po = $this->paidPo(300_000);
        // 10 x 25.000 = 250.000, but 300.000 is paid
        $this->revise($po, 25_000)->assertSessionHasNoErrors();

        $credit = ErpSupplierCredit::sole();
        $this->assertEquals(50_000, $credit->amount);
        $this->assertSame('Open', $credit->status);
        $open = $po->paymentAdvices()->first()->details()->where('payment_type', 'Pelunasan')->first();
        $this->assertSame('Cancelled', $open->approval_status, 'nothing left to pay');
        // the PO Payments tab says Cancelled, not Draft
        $this->get(route('erp.purchase-orders.show', $po))->assertOk()->assertSee('Cancelled</span>', false)->assertSee('Dibatalkan');

        // revised again a little higher: the credit shrinks, no second credit
        $this->revise($po->fresh(), 28_000)->assertSessionHasNoErrors();
        $this->assertSame(1, ErpSupplierCredit::count());
        $this->assertEquals(20_000, $credit->fresh()->amount);

        $this->actingInProject($this->finance)->get(route('erp.supplier-credits.index'))->assertOk()->assertSee($po->po_no);
        $this->get(route('erp.supplier-credits.show', $credit))->assertOk()->assertSee('Catat refund dari supplier');
        $this->post(route('erp.supplier-credits.refund', $credit), ['amount' => 30_000, 'date' => now()->toDateString()])
            ->assertSessionHas('error', 'Refund maksimal sisa saldo Rp 20.000.');
        $this->post(route('erp.supplier-credits.refund', $credit), ['amount' => 20_000, 'date' => now()->toDateString(), 'reference' => 'BCA mutasi 1'])
            ->assertSessionHas('success');
        $this->assertSame('Closed', $credit->fresh()->status);
        $this->assertEquals(0, $credit->fresh()->remaining);

        // procurement can look, not refund
        $this->actingInProject($this->buyer)->get(route('erp.supplier-credits.show', $credit))->assertOk();
        $this->post(route('erp.supplier-credits.refund', $credit), ['amount' => 1, 'date' => now()->toDateString()])->assertForbidden();
    }

    public function test_credit_is_offset_against_a_termin_of_another_po(): void
    {
        $po = $this->paidPo(300_000);
        $this->revise($po, 25_000)->assertSessionHasNoErrors();
        $credit = ErpSupplierCredit::sole();

        $other = $this->paidPo(100_000);
        $termin = $other->paymentAdvices()->first()->details()->where('payment_type', 'Pelunasan')->first();
        $termin->update(['approval_status' => 'Approved']);

        $this->actingInProject($this->finance)->get(route('erp.payment-advice-details.show', $termin))->assertOk()->assertSee('Potong dari Saldo Supplier');
        $this->post(route('erp.payment-advice-details.mark-paid', $termin), ['credit_id' => $credit->id, 'credit_amount' => 50_000, 'payment_receipt' => \Illuminate\Http\UploadedFile::fake()->create('bukti.pdf', 20, 'application/pdf')])
            ->assertSessionHas('success');

        $termin = $termin->fresh();
        $this->assertNotNull($termin->date_paid);
        $this->assertEquals(50_000, $termin->credit_offset);
        $this->assertSame('Closed', $credit->fresh()->status);
        $this->assertSame('offset', $credit->settlements()->first()->type);
        $this->get(route('erp.payment-advice-details.show', $termin))->assertSee('Dipotong Saldo Supplier');
    }

    public function test_a_shrink_under_a_termin_in_approval_is_refused(): void
    {
        $po = $this->paidPo(300_000);
        $po->paymentAdvices()->first()->details()->where('payment_type', 'Pelunasan')->update(['approval_status' => 'Submitted']);
        $this->revise($po, 25_000)->assertSessionHasErrors('items');
        $this->assertSame(0, ErpSupplierCredit::count());
        $this->assertEquals(1_000_000, $po->fresh()->total_po_amount_with_tax);
    }
}
