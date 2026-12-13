<?php

namespace Tests\Feature\Erp\Payment;

use Tests\ErpTestCase;

/** A Draft / Rejected termin can be edited in place, keeping its number and its place in the queue. */
class TerminEditTest extends ErpTestCase
{
    use PaymentFixtures;

    public function test_a_draft_termin_is_edited_in_place_within_the_pa_total(): void
    {
        $po = $this->makeApprovedPo(1_000_000);
        $pa = $this->makePaymentAdvice($po, 1_000_000, [300_000, 700_000], $this->finance());
        [$dp, $rest] = $pa->details()->orderBy('id')->get()->all();
        $finance = $this->finance();
        $put = fn ($termin, array $data) => $this->actingInProject($finance)->put(route('erp.payment-advice-details.update', $termin),
            $data + ['payment_type' => 'DP', 'payment_method' => 'Bank Transfer']);

        $this->actingInProject($finance)->get(route('erp.payment-advice-details.show', $dp))->assertOk()
            ->assertSee('Edit Termin')->assertSee('Nominal maksimal <strong>IDR 300.000</strong>', false);

        // 400.000 + 700.000 > 1.000.000
        $put($dp, ['payment_amount' => 400_000])->assertSessionHasErrors(['payment_amount' => 'Nominal termin maksimal Rp 300.000 (total PA dikurangi termin lain).']);

        // lower the other one first, then the DP can grow; number and order stay
        $put($rest, ['payment_amount' => 600_000, 'payment_type' => 'Pelunasan'])->assertSessionHas('success');
        $put($dp, ['payment_amount' => 400_000, 'remark' => 'DP 40%'])->assertSessionHas('success');
        $dp = $dp->fresh();
        $this->assertEquals(400_000, $dp->payment_amount_with_tax);
        $this->assertSame('DP 40%', $dp->remark);
        $this->assertNull($dp->previousUnapprovedDetail(), 'still first in the queue');
        $this->assertSame([$dp->id, $rest->id], $pa->details()->orderBy('id')->pluck('id')->all());

        // a termin in approval, approved or paid is locked
        $rest->update(['approval_status' => 'Submitted']);
        $put($rest, ['payment_amount' => 500_000])->assertSessionHas('error');
        $this->assertEquals(600_000, $rest->fresh()->payment_amount_with_tax);
        $this->get(route('erp.payment-advice-details.show', $rest))->assertDontSee('data-bs-target="#editTerminModal"', false);

        // a rejected termin can be fixed before it is submitted again
        $rest->update(['approval_status' => 'Rejected']);
        $put($rest, ['payment_amount' => 550_000])->assertSessionHas('success');
        $this->assertEquals(550_000, $rest->fresh()->payment_amount_with_tax);

        // only Finance (payment_advices.update)
        $this->actingInProject($this->makeUser('staff'))->put(route('erp.payment-advice-details.update', $dp), ['payment_amount' => 1, 'payment_type' => 'x', 'payment_method' => 'Cash'])->assertForbidden();
    }
}
