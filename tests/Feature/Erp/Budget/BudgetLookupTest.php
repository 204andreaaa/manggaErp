<?php

namespace Tests\Feature\Erp\Budget;

use App\Models\BudgetLookup;
use App\Models\Erp\AnnualBudgetPlan;
use Tests\ErpTestCase;

/** Master Area & Work Type: the Annual Budget Plan picks from it; values in use keep their name. */
class BudgetLookupTest extends ErpTestCase
{
    use BudgetFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsBudgetAdmin();
    }

    public function test_work_type_starts_with_cme_fo_itc_and_only_the_superadmin_manages_it(): void
    {
        $this->assertSame(['CME', 'FO', 'ITC'], BudgetLookup::options(BudgetLookup::WORK_TYPE)->all());

        $this->get(route('erp.budget-lookups.index', ['kind' => 'work_type']))->assertOk()->assertSee('CME');
        $this->post(route('erp.budget-lookups.store'), ['kind' => 'area', 'name' => ' Sumatra ', 'status' => 'active'])
            ->assertSessionHas('success');
        $this->assertTrue(BudgetLookup::where('kind', 'area')->where('name', 'Sumatra')->exists());
        $this->post(route('erp.budget-lookups.store'), ['kind' => 'area', 'name' => 'Sumatra', 'status' => 'active'])
            ->assertSessionHasErrors('name');
        // the same name is fine in the other list
        $this->post(route('erp.budget-lookups.store'), ['kind' => 'work_type', 'name' => 'Sumatra', 'status' => 'active'])
            ->assertSessionHas('success');

        $this->actingInProject($this->makeUser('admin'));
        $this->get(route('erp.budget-lookups.index'))->assertForbidden();
        $this->post(route('erp.budget-lookups.store'), ['kind' => 'area', 'name' => 'X', 'status' => 'active'])->assertForbidden();
    }

    public function test_annual_plan_takes_area_and_work_type_from_the_master_list(): void
    {
        $wid = $this->widWithBudget(500000);
        BudgetLookup::create(['kind' => 'area', 'name' => 'Jabodetabek', 'status' => 'active']);

        $this->get(route('erp.annual-budget-plans.index'))->assertOk()
            ->assertSee('<option value="Jabodetabek"', false)->assertSee('<option value="ITC"', false);

        $data = ['work_item_id' => $wid->id, 'year' => 2026, 'area' => 'Jabodetabek', 'work_type' => 'ITC', 'currency' => 'IDR', 'budget_amount' => 1000];
        $this->post(route('erp.annual-budget-plans.store'), array_merge($data, ['area' => 'Typo Area', 'work_type' => 'itc-x']))
            ->assertSessionHasErrors(['area', 'work_type']);
        $this->post(route('erp.annual-budget-plans.store'), $data)->assertSessionHas('success');
        $plan = AnnualBudgetPlan::sole();

        // a deactivated value is not offered to new plans, an old plan keeps it
        BudgetLookup::where('name', 'Jabodetabek')->update(['status' => 'inactive']);
        $this->post(route('erp.annual-budget-plans.store'), array_merge($data, ['year' => 2027]))->assertSessionHasErrors('area');
        $this->put(route('erp.annual-budget-plans.update', $plan), array_merge($data, ['budget_amount' => 2000]))
            ->assertSessionHas('success');
        $this->assertSame(2000.0, (float) $plan->fresh()->budget_amount);
    }

    public function test_a_value_in_use_cannot_be_renamed_or_deleted(): void
    {
        $wid = $this->widWithBudget(500000);
        $this->createAnnual($wid, 1000, ['area' => 'Sumatra', 'work_type' => 'FO']);
        $used = BudgetLookup::where('kind', 'area')->where('name', 'Sumatra')->sole();
        $unused = BudgetLookup::create(['kind' => 'area', 'name' => 'Kalimantan', 'status' => 'active']);

        $this->put(route('erp.budget-lookups.update', $used), ['name' => 'Sumatera', 'status' => 'active'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak bisa diganti'));
        $this->delete(route('erp.budget-lookups.destroy', $used))->assertSessionHas('error');
        $this->put(route('erp.budget-lookups.update', $used), ['name' => 'Sumatra', 'status' => 'inactive'])
            ->assertSessionHas('success');
        $this->assertSame('inactive', $used->fresh()->status);

        $this->put(route('erp.budget-lookups.update', $unused), ['name' => 'Kalimantan Timur', 'status' => 'active'])
            ->assertSessionHas('success');
        $this->delete(route('erp.budget-lookups.destroy', $unused))->assertSessionHas('success');
        $this->assertNull($unused->fresh());
    }

    public function test_the_wid_form_shows_the_jatah_left_and_area_placeholder(): void
    {
        $wid = $this->widWithBudget(1000000, 1000000);

        $this->get(route('erp.work-items.index'))->assertOk()
            ->assertSee('Area, e.g. Sumatra, Jabodetabek')
            ->assertSee('data-available="0"', false)
            ->assertDontSee('disesuaikan otomatis');

        // the server refuses more than the jatah, nothing is capped silently
        $this->postJson(route('erp.work-items.store'), [
            'sub_project_id' => $wid->sub_project_id, 'name' => 'Jabodetabek', 'allocated_budget' => 1,
        ])->assertStatus(422)->assertJson(['message' => true]);
    }
}
