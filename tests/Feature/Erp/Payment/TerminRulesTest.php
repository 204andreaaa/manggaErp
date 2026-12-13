<?php

namespace Tests\Feature\Erp\Payment;

use App\Models\Erp\ErpPaymentAdviceDetail;
use Illuminate\Http\UploadedFile;
use Tests\ErpTestCase;

/**
 * Termin checks from the Finance review: proof of payment is required, cancelled termins
 * neither block the queue nor eat the unscheduled amount, a termin in approval cannot be
 * deleted, and whoever may mark termins paid gets the button.
 */
class TerminRulesTest extends ErpTestCase
{
    use PaymentFixtures;

    public function test_mark_as_paid_requires_the_transfer_receipt(): void
    {
        $po = $this->makeApprovedPo(1_000_000);
        $pa = $this->makePaymentAdvice($po, 1_000_000, [1_000_000], $this->finance());
        $termin = $pa->details()->first();
        $termin->update(['approval_status' => 'Approved', 'approved_date' => now()]);

        $this->actingInProject($this->finance());
        $this->get(route('erp.payment-advice-details.show', $termin))->assertOk()
            ->assertSee('id="btnMarkPaid" disabled', false)
            ->assertSee('Upload Bukti Slip Transfer Bank <span class="text-danger">*</span>', false);

        $this->post(route('erp.payment-advice-details.mark-paid', $termin))
            ->assertSessionHasErrors(['payment_receipt' => 'Bukti pembayaran (slip transfer) wajib diupload sebelum termin ditandai dibayar.']);
        $this->assertNull($termin->fresh()->date_paid);

        $this->post(route('erp.payment-advice-details.mark-paid', $termin), ['payment_receipt' => UploadedFile::fake()->create('bukti.pdf', 20, 'application/pdf')])
            ->assertSessionHas('success');
        $this->trackUpload($termin->fresh()->payment_receipt);
        $this->assertNotNull($termin->fresh()->date_paid);
        $this->assertNotNull($termin->fresh()->payment_receipt);

        // the PA's termin table shows it as paid
        $this->get(route('erp.payment-advices.show', $pa))->assertSee('bx-check-double me-1"></i>Paid', false);
    }

    public function test_a_ceo_with_mark_paid_gets_the_button(): void
    {
        $po = $this->makeApprovedPo(500_000);
        $pa = $this->makePaymentAdvice($po, 500_000, [500_000], $this->finance());
        $termin = $pa->details()->first();
        $termin->update(['approval_status' => 'Approved', 'approved_date' => now()]);

        $this->actingInProject($this->makeUser('ceo'))->get(route('erp.payment-advice-details.show', $termin))->assertOk()
            ->assertSee('data-bs-target="#markPaidModal"', false);
    }

    public function test_cancelled_termins_do_not_block_or_count_and_a_submitted_termin_stays(): void
    {
        $po = $this->makeApprovedPo(1_000_000);
        $pa = $this->makePaymentAdvice($po, 1_000_000, [300_000, 700_000], $this->finance());
        [$first, $second] = $pa->details()->orderBy('id')->get()->all();
        $first->update(['approval_status' => 'Cancelled']);

        // the cancelled first termin no longer locks the second
        $this->assertNull($second->fresh()->previousUnapprovedDetail());

        // 300.000 of the invoice is unscheduled again and can get a new termin
        $this->actingInProject($this->finance())
            ->post(route('erp.payment-advice-details.store', $pa), ['payment_amount' => 300_000, 'payment_method' => 'Bank Transfer', 'payment_type' => 'Pengganti'])
            ->assertSessionHas('success');
        $this->assertSame(3, $pa->details()->count());
        $this->get(route('erp.payment-advices.show', $pa))->assertSee('Cancelled');

        // a termin in approval cannot be deleted
        $second->update(['approval_status' => 'Submitted']);
        $this->delete(route('erp.payment-advice-details.destroy', $second))->assertSessionHas('error');
        $this->assertNotNull(ErpPaymentAdviceDetail::find($second->id));
    }
}
