<?php

namespace Tests\Feature\Erp\Payment;

use App\Models\Erp\ErpGoodsReceipt;
use Tests\ErpTestCase;

/**
 * A termin is not tied to one GR. The termin page shows a "Kelengkapan Dokumen" box (PO, vendor
 * invoice, every GR of the PO with print links) as information only: it never blocks a submit.
 */
class TerminDocumentsTest extends ErpTestCase
{
    use PaymentFixtures;

    public function test_termin_page_lists_the_documents_without_a_gr_picker(): void
    {
        $po = $this->makeApprovedPo(1_000_000);
        $pa = $this->makePaymentAdvice($po, 1_000_000, [1_000_000]);
        $termin = $pa->details()->first();
        $termin->update(['invoice_no' => 'INV-77']);
        $first = ErpGoodsReceipt::create(['do_no' => 'GR-DOC-1', 'erp_purchase_order_id' => $po->id, 'status' => 'Received']);
        $second = ErpGoodsReceipt::create(['do_no' => 'GR-DOC-2', 'erp_purchase_order_id' => $po->id, 'status' => 'Recorded']);

        $this->actingInProject($this->finance())->get(route('erp.payment-advice-details.show', $termin))->assertOk()
            ->assertSee('Kelengkapan Dokumen')
            ->assertSee('INV-77')
            ->assertSee(route('erp.purchase-orders.print', $po), false)
            ->assertSee(route('erp.goods-receipts.print', $first), false)
            ->assertSee(route('erp.goods-receipts.print', $second), false)
            ->assertDontSee('name="erp_goods_receipt_id"', false)
            ->assertDontSee('Linked Termin')
            ->assertDontSee('Referensi Dokumen GR');
    }

    public function test_a_dp_without_any_gr_can_be_submitted_and_is_not_linked_to_a_gr(): void
    {
        $this->configureApprovalLevels([['role' => 'ceo']]);
        $po = $this->makeApprovedPo(1_000_000);
        $pa = $this->makePaymentAdvice($po, 1_000_000, [300_000]);
        $dp = $pa->details()->first();
        $finance = $this->finance();

        $this->actingInProject($finance)->get(route('erp.payment-advice-details.show', $dp))->assertOk()
            ->assertSee('Belum ada GR (wajar untuk DP / sebelum barang datang)');

        $this->post(route('erp.payment-advice-details.submit', $dp), ['invoice_no' => 'INV-DP'])->assertSessionHas('success');
        $this->assertSame('Submitted', $dp->fresh()->approval_status);

        // once goods arrive, a new termin is still not tied to the first GR any more
        $gr = ErpGoodsReceipt::create(['do_no' => 'GR-DOC-3', 'erp_purchase_order_id' => $po->id, 'status' => 'Received']);
        $this->post(route('erp.payment-advice-details.store', $pa), [
            'payment_amount' => 200_000, 'payment_method' => 'Bank Transfer', 'payment_type' => 'Termin 2',
            'erp_goods_receipt_id' => $gr->id,
        ])->assertSessionHas('success');
        $this->assertNull($pa->details()->where('payment_type', 'Termin 2')->value('erp_goods_receipt_id'));
        $this->assertNull($dp->fresh()->erp_goods_receipt_id);
    }
}
