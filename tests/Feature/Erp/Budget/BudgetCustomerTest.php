<?php

namespace Tests\Feature\Erp\Budget;

use App\Models\Erp\ErpBudgetCustomer;
use App\Models\Erp\ErpCustomer;
use App\Models\Erp\ErpSubProject;
use App\Models\Erp\ErpWorkItem;
use Tests\ErpTestCase;

/**
 * Finance's tree: Budget Parent (yearly) -> customer share -> code project -> WID.
 * Shares may not exceed the year, WIDs may not exceed their customer's share.
 */
class BudgetCustomerTest extends ErpTestCase
{
    use BudgetFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsBudgetAdmin();
    }

    private function customer(string $code, array $attributes = []): ErpCustomer
    {
        return ErpCustomer::create(array_merge(['customer_code' => $code, 'name' => 'Customer '.$code, 'status' => 'active'], $attributes));
    }

    public function test_customer_shares_come_out_of_the_yearly_budget_and_cannot_exceed_it(): void
    {
        $parent = $this->createParent(1000000);
        $ift = $this->createShare($parent, 600000, $this->customer('IFT'));
        $this->assertSame(400000.0, $this->remaining($parent));
        $this->assertSame(600000.0, $this->remaining($ift));

        $this->post(route('erp.budget-customers.store', $parent), ['customer_id' => $this->customer('IOH')->id, 'allocated_budget' => 400001])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sisa yang bisa dibagi Rp 400.000'));
        $this->assertSame(1, $parent->budgetCustomers()->count());

        // raising a share is checked against the rest of the year too
        $this->put(route('erp.budget-customers.update', $ift), ['allocated_budget' => 1000001])->assertSessionHas('error');
        $this->put(route('erp.budget-customers.update', $ift), ['allocated_budget' => 1000000])->assertSessionHas('success');
        $this->assertSame(0.0, $this->remaining($parent));
    }

    public function test_one_share_per_customer_per_year_and_only_active_customers(): void
    {
        $parent = $this->createParent(1000000);
        $ift = $this->customer('IFT');
        $this->createShare($parent, 100000, $ift);

        $this->post(route('erp.budget-customers.store', $parent), ['customer_id' => $ift->id, 'allocated_budget' => 1])
            ->assertSessionHasErrors('customer_id');
        $this->post(route('erp.budget-customers.store', $parent), ['customer_id' => $this->customer('OLD', ['status' => 'inactive'])->id, 'allocated_budget' => 1])
            ->assertSessionHasErrors('customer_id');

        // the same customer gets its own share in another year
        $this->createShare($this->createParent(500000, ['year' => 2027]), 200000, $ift);
        $this->assertSame(2, ErpBudgetCustomer::where('customer_id', $ift->id)->count());
    }

    public function test_wids_draw_from_their_customer_share_not_from_the_whole_year(): void
    {
        $parent = $this->createParent(1000000);
        $ift = $this->createShare($parent, 300000, $this->customer('IFT'));
        $this->createShare($parent, 700000, $this->customer('IOH'));
        $sub = $this->createSubProject($ift);

        $this->createWid($sub, 200000);
        $response = $this->postJson(route('erp.work-items.store'), [
            'sub_project_id' => $sub->id, 'wid_code' => 'WID-OVER', 'name' => 'Over', 'allocated_budget' => 100001,
        ])->assertStatus(422);

        $this->assertStringContainsString('Budget Customer', $response->json('message'));
        $this->assertStringContainsString('Sisa Tersedia: Rp 100.000', $response->json('message'));
        $this->assertFalse(ErpWorkItem::where('wid_code', 'WID-OVER')->exists());
        $this->assertSame(100000.0, $this->remaining($ift));
        $this->assertSame(0.0, $this->remaining($parent), 'WIDs inside a share do not touch the year again');
    }

    public function test_a_share_cannot_drop_below_its_wids_or_be_deleted_while_used(): void
    {
        $parent = $this->createParent(1000000);
        $share = $this->createShare($parent, 500000, $this->customer('IFT'));
        $sub = $this->createSubProject($share);
        $this->createWid($sub, 300000);

        $this->put(route('erp.budget-customers.update', $share), ['allocated_budget' => 299999])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Rp 300.000'));
        $this->delete(route('erp.budget-customers.destroy', $share))->assertSessionHas('error');
        $this->assertNotNull($share->fresh());

        $this->put(route('erp.budget-customers.update', $share), ['allocated_budget' => 300000])->assertSessionHas('success');
        $this->assertSame(0.0, $this->remaining($share));
        $this->assertSame(700000.0, $this->remaining($parent));
    }

    public function test_an_unused_share_goes_back_to_the_year_and_its_customer_can_then_be_deleted(): void
    {
        $parent = $this->createParent(1000000);
        $customer = $this->customer('IFT');
        $share = $this->createShare($parent, 400000, $customer);

        $this->delete(route('erp.customers.destroy', $customer))->assertSessionHas('error', fn ($m) => str_contains($m, 'Budget Customer: 1'));

        $this->delete(route('erp.budget-customers.destroy', $share))->assertSessionHas('success');
        $this->assertSame(1000000.0, $this->remaining($parent));
        $this->delete(route('erp.customers.destroy', $customer))->assertSessionHas('success');
    }

    public function test_an_older_code_project_without_customer_still_draws_from_the_budget_parent(): void
    {
        $parent = $this->createParent(1000000);
        $this->createShare($parent, 600000, $this->customer('IFT'));
        $legacy = ErpSubProject::create(['budget_parent_id' => $parent->id, 'sub_project_code' => 'SP-OLD', 'name' => 'Lama']);

        $this->postJson(route('erp.work-items.store'), [
            'sub_project_id' => $legacy->id, 'wid_code' => 'WID-OLD-1', 'name' => 'x', 'allocated_budget' => 400001,
        ])->assertStatus(422);
        $this->createWid($legacy, 400000, 'WID-OLD-2');

        $this->assertSame(0.0, $this->remaining($parent));
    }

    public function test_the_customer_and_its_kam_show_on_the_budget_pages(): void
    {
        $kam = $this->makeUser('staff', [], ['name' => 'Kam Andi']);
        $parent = $this->createParent(1000000);
        $share = $this->createShare($parent, 500000, $this->customer('IFT', ['name' => 'PT IFT Indonesia', 'kam_user_id' => $kam->id]));
        $sub = $this->createSubProject($share);
        $annual = $this->createAnnual($this->createWid($sub, 100000), 50000);

        $this->get(route('erp.budget-parents.show', $parent))->assertOk()
            ->assertSee('Budget per Customer')->assertSee('PT IFT Indonesia')->assertSee('Kam Andi')
            // number tiles and the related lists as tabs
            ->assertSee('Sisa Budget')->assertSee('IDR 500.000')->assertSee('data-sf-target="rel-customers"', false)
            // app-wide Rupiah fields, digits-only numbers and searchable dropdowns
            ->assertSee('js/erp-inputs.js', false)->assertSee('select2-bootstrap-5-theme', false);
        $this->get(route('erp.sub-projects.show', $sub))->assertOk()->assertSee('PT IFT Indonesia')->assertSee('Kam Andi');
        $this->get(route('erp.annual-budget-plans.show', $annual))->assertOk()->assertSee('Kam Andi');
    }

    public function test_the_budget_customer_page_lists_every_share_and_adds_one_by_picking_the_budget_parent(): void
    {
        $first = $this->createParent(1000000, ['name' => 'Mandau 2026']);
        $second = $this->createParent(500000, ['name' => 'Mandau 2027']);
        $this->createShare($first, 300000, $this->customer('IFT', ['name' => 'PT Infra Nusantara']));

        $this->get(route('erp.budget-customers.index'))->assertOk()
            ->assertSee('Tambah Jatah Customer')->assertSee('Mandau 2026')->assertSee('PT Infra Nusantara');

        $ioh = $this->customer('IOH', ['name' => 'PT Indosat']);
        $this->post(route('erp.budget-customers.add'), ['budget_parent_id' => $second->id, 'customer_id' => $ioh->id, 'allocated_budget' => 200000])
            ->assertSessionHas('success');
        $this->assertSame(300000.0, $this->remaining($second));

        // same checks as from the Budget Parent page
        $this->post(route('erp.budget-customers.add'), ['budget_parent_id' => $second->id, 'customer_id' => $this->customer('XL')->id, 'allocated_budget' => 300001])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sisa yang bisa dibagi Rp 300.000'));
        $this->post(route('erp.budget-customers.add'), ['customer_id' => $ioh->id, 'allocated_budget' => 1])->assertSessionHasErrors('budget_parent_id');

        // filter per Budget Parent
        $this->get(route('erp.budget-customers.index', ['budget_parent_id' => $second->id]))->assertOk()
            ->assertSee('Jatah Customer (1)')->assertSee('Mandau 2027');
        $this->get(route('erp.budget-customers.index'))->assertSee('Jatah Customer (2)');

        // view only: the list opens, nothing can be changed
        $viewer = $this->makeUser('staff', ['budget_parents.view']);
        $this->actingInProject($viewer)->get(route('erp.budget-customers.index'))->assertOk()->assertDontSee('Tambah Jatah Customer');
        $this->post(route('erp.budget-customers.add'), ['budget_parent_id' => $second->id, 'customer_id' => $ioh->id, 'allocated_budget' => 1])->assertForbidden();
    }
}
