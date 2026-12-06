<?php

namespace Tests\Feature\Erp\Budget;

use App\Models\Erp\ErpBudgetParent;
use Tests\ErpTestCase;

/**
 * Budget Parent = the yearly budget, shared out to customers (Budget Customer);
 * a Sub Project (code project) belongs to one customer share.
 */
class BudgetParentAndSubProjectTest extends ErpTestCase
{
    use BudgetFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsBudgetAdmin();
    }

    private function parentPayload(ErpBudgetParent $parent, float $total): array
    {
        return ['budget_code' => $parent->budget_code, 'name' => $parent->name, 'year' => 2026, 'total_budget' => $total, 'status' => 'Active'];
    }

    public function test_new_budget_parent_starts_with_remaining_equal_to_total_and_keeps_its_year(): void
    {
        $parent = $this->createParent(750000);

        $this->assertSame(750000.0, (float) $parent->total_budget);
        $this->assertSame(750000.0, (float) $parent->remaining_budget);
        $this->assertSame(2026, (int) $parent->year);
    }

    public function test_budget_parent_code_must_be_unique_and_the_year_is_required(): void
    {
        $this->createParent(100, ['budget_code' => 'BP-DUP']);

        $this->postJson(route('erp.budget-parents.store'), [
            'budget_code' => 'BP-DUP', 'name' => 'Again', 'total_budget' => 100, 'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['budget_code', 'year']);
    }

    public function test_editing_total_recalculates_remaining_minus_the_customer_shares(): void
    {
        $parent = $this->createParent(1000000);
        $this->createWid($this->createSubProject($this->createShare($parent, 400000)), 300000);
        $this->assertSame(600000.0, $this->remaining($parent), 'the share leaves the parent, not the WID inside it');

        $this->putJson(route('erp.budget-parents.update', $parent), $this->parentPayload($parent, 2000000))
            ->assertOk()->assertJson(['success' => 'Budget Parent updated successfully']);

        $this->assertSame(1600000.0, $this->remaining($parent));
    }

    public function test_total_cannot_drop_below_what_is_shared_out(): void
    {
        $parent = $this->createParent(1000000);
        $this->createShare($parent, 600000);

        $this->putJson(route('erp.budget-parents.update', $parent), $this->parentPayload($parent, 500000))
            ->assertStatus(422)->assertJsonFragment(['message' => 'Total Budget tidak boleh lebih kecil dari yang sudah dibagi ke customer / dialokasikan ke WID (Rp 600.000).']);

        $parent->refresh();
        $this->assertSame(1000000.0, (float) $parent->total_budget);
        $this->assertSame(400000.0, (float) $parent->remaining_budget);
    }

    public function test_moving_a_sub_project_moves_its_wids_between_customer_shares(): void
    {
        $from = $this->createShare($this->createParent(1000000), 1000000);
        $to = $this->createShare($this->createParent(1000000), 300000);
        $sub = $this->createSubProject($from);
        $this->createWid($sub, 250000);
        $this->assertSame(750000.0, $this->remaining($from));

        $this->putJson(route('erp.sub-projects.update', $sub), [
            'budget_customer_id' => $to->id, 'sub_project_code' => $sub->sub_project_code, 'name' => $sub->name,
        ])->assertOk();

        $this->assertSame(1000000.0, $this->remaining($from));
        $this->assertSame(50000.0, $this->remaining($to));
        $this->assertSame($to->budget_parent_id, (int) $sub->fresh()->budget_parent_id, 'the Budget Parent follows the share');
    }

    public function test_a_sub_project_cannot_move_to_a_share_too_small_for_its_wids(): void
    {
        $from = $this->createShare($this->createParent(1000000), 1000000);
        $to = $this->createShare($this->createParent(1000000), 100000);
        $sub = $this->createSubProject($from);
        $this->createWid($sub, 250000);

        $response = $this->putJson(route('erp.sub-projects.update', $sub), [
            'budget_customer_id' => $to->id, 'sub_project_code' => $sub->sub_project_code, 'name' => $sub->name,
        ])->assertStatus(422);

        $this->assertStringContainsString('sisa jatah', $response->json('message'));
        $this->assertSame($from->id, (int) $sub->fresh()->budget_customer_id);
        $this->assertSame(100000.0, $this->remaining($to));
    }

    public function test_sub_project_store_needs_a_customer_share_and_a_unique_code(): void
    {
        $parent = $this->createParent(1000);
        $this->createSubProject($parent, 'SP-SAME');

        $this->postJson(route('erp.sub-projects.store'), [
            'budget_customer_id' => 999999, 'sub_project_code' => 'SP-SAME', 'name' => 'x',
        ])->assertStatus(422)->assertJsonValidationErrors(['budget_customer_id', 'sub_project_code']);

        // the Budget Parent alone is not enough any more
        $this->postJson(route('erp.sub-projects.store'), [
            'budget_parent_id' => $parent->id, 'sub_project_code' => 'SP-NEW', 'name' => 'x',
        ])->assertStatus(422)->assertJsonValidationErrors('budget_customer_id');
    }

    public function test_deleting_a_sub_project_returns_its_wids_to_the_customer_share(): void
    {
        $parent = $this->createParent(1000000);
        $sub = $this->createSubProject($parent);
        $this->createWid($sub, 400000);
        $this->assertSame(600000.0, $this->remaining($this->shareOf($parent)));

        $this->deleteJson(route('erp.sub-projects.destroy', $sub))->assertOk();

        // Soft-deleted sub project: its WIDs no longer count against the share.
        $this->assertSame(1000000.0, $this->remaining($this->shareOf($parent)));
    }

    public function test_an_empty_budget_parent_can_be_deleted_but_not_one_with_customer_shares(): void
    {
        $empty = $this->createParent(1000);
        $this->deleteJson(route('erp.budget-parents.destroy', $empty))->assertOk();
        $this->assertSoftDeleted($empty);
        $this->assertNull(ErpBudgetParent::find($empty->id));

        $shared = $this->createParent(1000);
        $this->createShare($shared, 500);
        $this->deleteJson(route('erp.budget-parents.destroy', $shared))->assertStatus(422);
        $this->assertNotNull($shared->fresh());
    }
}
