<?php

namespace Tests\Feature\Erp\Budget;

use App\Models\Erp\ErpCustomer;
use Tests\ErpTestCase;

/** The tree page: Budget Parent -> customer -> code project -> WID -> expense type. */
class BudgetRecapTest extends ErpTestCase
{
    use BudgetFixtures;

    public function test_the_recap_shows_the_whole_tree_with_its_figures(): void
    {
        $this->loginAsBudgetAdmin();
        $kam = $this->makeUser('staff', [], ['name' => 'Kam Budi']);
        $parent = $this->createParent(50_000_000, ['name' => 'Budget 2026']);
        $share = $this->createShare($parent, 10_000_000, ErpCustomer::create(['customer_code' => 'IFT', 'name' => 'PT IFT', 'kam_user_id' => $kam->id, 'status' => 'active']));
        $this->createShare($parent, 5_000_000, ErpCustomer::create(['customer_code' => 'IOH', 'name' => 'Indosat', 'status' => 'active']));
        $sub = $this->createSubProject($share, 'SP-IFT1');
        $wid = $this->createWid($sub, 3_000_000, 'WID-IFT1-001');
        $annual = $this->createAnnual($wid, 2_000_000);
        $detail = $this->createDetail($this->createMonthly($annual, 2_000_000), 'Materials', 1_500_000);
        $this->approvedKasbon($detail, 400_000);

        $this->get(route('erp.budget-recap.index', ['year' => 2026]))->assertOk()
            ->assertSeeInOrder(['Budget 2026', 'IFT - PT IFT', 'Kam Budi', 'SP-IFT1', 'WID-IFT1-001', 'Materials'])
            ->assertSee('IOH - Indosat')->assertSee('Belum ada code project.')
            ->assertSee('50.000.000')   // yearly total
            ->assertSee('35.000.000')   // not shared out yet
            ->assertSee('1.500.000')    // Materials plan
            ->assertSee('1.100.000');   // Materials left after the kasbon

        // another year shows none of the 2026 tree (the parent stays in the filter list)
        $this->get(route('erp.budget-recap.index', ['year' => 2030]))->assertOk()
            ->assertSee('Belum ada Budget Parent tahun 2030')->assertDontSee('WID-IFT1-001');
    }

    public function test_only_budget_viewers_open_the_recap(): void
    {
        $this->actingInProject($this->makeUser('logistik'));
        $this->get(route('erp.budget-recap.index'))->assertForbidden();

        $this->actingInProject($this->makeUser('finance'));
        $this->get(route('erp.budget-recap.index'))->assertOk()->assertSee('Rekap Budget');
    }
}
