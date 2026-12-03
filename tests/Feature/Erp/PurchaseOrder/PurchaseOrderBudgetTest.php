<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpWorkItem;
use App\Models\Erp\RequestForm;
use App\Models\ExpenseType;
use App\Models\User;
use App\Services\BudgetRollupService;

/**
 * A Project PO draws from one Budget Plan Detail per line: WID + area / work type of the
 * RF line, month of the PO date, expense type of the RF. Submitted books, Approved is
 * actual, Draft / Rejected / Cancelled hold nothing.
 */
class PurchaseOrderBudgetTest extends PurchaseOrderTestCase
{
    private ErpWorkItem $wid;

    private User $buyer;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wid = $this->makeWorkItem(1_000_000);
        $this->buyer = $this->makeUser('procurement');
        $this->manager = $this->makeUser('manager');
        $this->poLevel(1, $this->manager);
    }

    private function po(float $unitCost, array $rfItem = [], array $rf = [], array $overrides = []): ErpPurchaseOrder
    {
        $rf = $this->makeApprovedRf([array_merge(['qty' => 1, 'unit_cost' => $unitCost, 'wid' => 'WID-001'], $rfItem)], $rf);

        return $this->createPoViaHttp($this->buyer, $rf, $overrides);
    }

    private function submit(ErpPurchaseOrder $po)
    {
        return $this->actingInProject($this->buyer)->post(route('erp.purchase-orders.submit', $po));
    }

    public function test_a_waiting_po_books_the_budget_so_a_second_po_cannot_take_it_too(): void
    {
        $first = $this->po(700_000);
        $second = $this->po(400_000);

        $this->submit($first)->assertSessionHas('success');
        $this->assertSame('Submitted', $first->fresh()->status);
        $this->assertEquals(300_000, $this->budgetLeft($this->wid));
        $this->assertSame($this->budgetDetail($this->wid)->id, (int) $first->items()->first()->budget_plan_detail_id);

        $this->submit($second)->assertSessionHas('error', fn ($m) => str_contains($m, 'sisa Rp 300.000'));
        $this->assertSame('Draft', $second->fresh()->status);

        // rejecting the first gives its booking back, then the second fits
        $this->actingInProject($this->manager)->post(route('erp.purchase-orders.reject', $first), ['comments' => 'tunda']);
        $this->assertEquals(1_000_000, $this->budgetLeft($this->wid));
        $this->submit($second)->assertSessionHas('success');
        $this->assertEquals(600_000, $this->budgetLeft($this->wid));
    }

    public function test_the_rf_line_area_picks_the_annual_plan_and_the_po_date_picks_the_month(): void
    {
        // another month of this year than the current one
        $otherMonth = now()->month === 12 ? 11 : now()->month + 1;
        $this->makeBudgetPlan($this->wid, 500_000, 'Bandung', 'Civil');
        $bandung = $this->makeBudgetPlan($this->wid, 500_000, 'Bandung', 'Civil', 'Materials', $otherMonth);

        $po = $this->po(200_000, ['area' => 'Bandung', 'work_type' => 'Civil'], [], [
            'date' => now()->setDate(now()->year, $otherMonth, 1)->toDateString(),
        ]);
        $this->submit($po);
        $this->assertSame('Submitted', $po->fresh()->status, (string) session('error'));

        $this->assertSame($bandung->id, (int) $po->items()->first()->budget_plan_detail_id);
        $this->assertEquals(300_000, BudgetRollupService::detailRemaining($bandung->fresh()));
        $this->assertEquals(1_000_000, $this->budgetLeft($this->wid), 'the Jakarta plan is untouched');
    }

    public function test_a_line_without_area_needs_the_wid_to_have_a_single_annual_plan(): void
    {
        $this->makeBudgetPlan($this->wid, 500_000, 'Bandung', 'Civil');
        $po = $this->po(100_000);

        $this->submit($po)->assertSessionHas('error', fn ($m) => str_contains($m, 'Area / Jenis Pekerjaan belum diisi'));
        $this->assertSame('Draft', $po->fresh()->status);
    }

    public function test_the_month_needs_a_detail_of_the_rf_expense_type(): void
    {
        $po = $this->po(100_000, [], ['expense_type_id' => ExpenseType::idOf('Office')]);

        $this->submit($po)->assertSessionHas('error', fn ($m) => str_contains($m, 'Budget Plan Detail "Office" belum ada'));
        $this->assertSame('Draft', $po->fresh()->status);
    }

    public function test_the_last_approval_is_refused_when_the_plan_was_lowered_meanwhile(): void
    {
        $po = $this->po(800_000);
        $this->submit($po)->assertSessionHas('success');

        $detail = $this->budgetDetail($this->wid);
        $detail->update(['amount' => 500_000]);
        BudgetRollupService::recalculateDetail($detail->id);

        $this->actingInProject($this->manager)->post(route('erp.purchase-orders.approve', $po))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak cukup'));
        $this->assertSame('Submitted', $po->fresh()->status);
    }

    public function test_the_po_page_shows_the_budget_before_and_after_submit(): void
    {
        $po = $this->po(250_000);
        $code = $this->budgetDetail($this->wid)->code;

        $this->actingInProject($this->buyer)->get(route('erp.purchase-orders.show', $po))->assertOk()
            ->assertSee($code)->assertSee('Saat di-submit, PO ini memesan budget')->assertSee('IDR 750.000');

        $this->submit($po);
        $this->get(route('erp.purchase-orders.show', $po))->assertOk()
            ->assertSee('sedang memesan (booking) budget')->assertSee('IDR 750.000');
    }

    public function test_a_non_project_po_does_not_touch_the_project_budget(): void
    {
        $rf = $this->makeApprovedRf([['qty' => 1, 'unit_cost' => 5_000_000]], ['record_type' => 'non_project', 'is_project' => false, 'project_code' => null]);
        $po = $this->createPoViaHttp($this->buyer, $rf);

        $this->actingInProject($this->buyer)->get(route('erp.purchase-orders.show', $po))->assertOk()->assertDontSee('Sisa setelah PO');
        $this->submit($po)->assertSessionHas('success');
        $this->actingInProject($this->manager)->post(route('erp.purchase-orders.approve', $po))->assertSessionHas('success');

        $this->assertSame('Approved', $po->fresh()->status);
        $this->assertNull($po->items()->first()->budget_plan_detail_id);
        $this->assertEquals(1_000_000, $this->budgetLeft($this->wid));
    }

    public function test_an_expense_type_used_by_an_rf_cannot_be_deleted(): void
    {
        $this->makeApprovedRf([['qty' => 1, 'unit_cost' => 1, 'wid' => 'WID-001']], ['expense_type_id' => ExpenseType::idOf('Utilities')]);
        $utilities = ExpenseType::where('name', 'Utilities')->firstOrFail();

        $this->actingInProject($this->makeUser('superadmin'))
            ->delete(route('erp.expense-types.destroy', $utilities))
            ->assertSessionHas('error');

        $this->assertNotNull($utilities->fresh());
    }
}
