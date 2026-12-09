<?php

namespace Tests\Feature\Erp\MasterData;

use Tests\ErpTestCase;

class PaymentTermTest extends ErpTestCase
{
    public function test_payment_terms_follow_their_own_permission_keys(): void
    {
        $this->actingInProject($this->makeUser('staff'));
        $this->get(route('erp.payment-terms.index'))->assertForbidden();

        // Granted from the Roles screen as payment_terms.* (config/menu.php).
        $this->actingInProject($this->makeUser('term_viewer', ['payment_terms.view']));
        $this->get(route('erp.payment-terms.index'))->assertOk();
    }

    public function test_a_term_can_be_switched_off_and_on_and_its_edit_form_holds_the_schedule(): void
    {
        $schedule = [['name' => 'DP', 'percentage' => 30], ['name' => 'Pelunasan', 'percentage' => 70]];
        $term = \App\Models\Erp\ErpPaymentTerm::create(['name' => 'DP 30', 'is_active' => true, 'term_schedule' => $schedule]);
        $this->actingInProject($this->makeUser('term_admin', ['payment_terms.view', 'payment_terms.update']));

        // the edit form sits outside the table, so the browser keeps its fields (schedule, Active) inside it
        $html = $this->get(route('erp.payment-terms.index'))->assertOk()->getContent();
        $table = substr($html, strpos($html, '<table'), strpos($html, '</table>') - strpos($html, '<table'));
        $this->assertStringNotContainsString('<form', $table);
        $this->assertMatchesRegularExpression('/<form action="[^"]*payment-terms\/'.$term->id.'"[^>]*class="term-form">.*?name="is_active" value="0".*?name="is_active" value="1".*?class="term-schedule-input" value="[^"]*Pelunasan[^"]*".*?<\/form>/s', $html);

        // the form posts is_active=0 (hidden) or 1 (ticked)
        $put = fn (array $active) => $this->put(route('erp.payment-terms.update', $term), ['name' => 'DP 30', 'term_schedule' => json_encode($schedule)] + $active);
        $put(['is_active' => '0'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertFalse($term->fresh()->is_active);
        $put(['is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($term->fresh()->is_active);
        $this->assertSame($schedule, $term->fresh()->term_schedule);
    }
}
