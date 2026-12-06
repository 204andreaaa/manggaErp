<?php

namespace Tests\Feature\Erp;

use App\Models\Department;
use App\Models\Erp\ErpDepartmentBudget;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\RequestForm;
use App\Models\ExpenseType;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\ErpTestCase;
use Tests\Feature\Erp\RequestForm\RequestFormFixtures;

/**
 * Anggaran Departemen: each division head enters their own department's budget
 * per year and expense type; non project RFs get a warning (never a block).
 */
class DepartmentBudgetTest extends ErpTestCase
{
    use RequestFormFixtures;

    private User $head;

    private Department $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->head = $this->makeUser('head_finance');
        $this->finance = $this->giveDepartment($this->head, 'Finance');
    }

    private function save(User $user, Department $department, array $amounts, int $year = 2026)
    {
        return $this->actingInProject($user)->post(route('erp.department-budgets.store'), [
            'department_id' => $department->id, 'year' => $year, 'amounts' => $amounts,
        ]);
    }

    /** A non project RF of the department plus, optionally, an approved PO of it. */
    private function spend(Department $department, string $type, float $poAmount, string $poStatus = 'Approved'): RequestForm
    {
        $rf = RequestForm::create([
            'rf_no' => 'RF-'.Str::random(6), 'record_type' => 'non_project', 'department_id' => $department->id,
            'rf_date' => '2026-03-01', 'status' => 'Approved', 'total_amount' => $poAmount, 'expense_type_id' => ExpenseType::idOf($type),
        ]);
        ErpPurchaseOrder::create([
            'po_no' => 'PO-'.Str::random(6), 'request_form_id' => $rf->id, 'date' => '2026-03-05', 'status' => $poStatus,
            'total_po_amount_with_tax' => $poAmount,
        ]);

        return $rf;
    }

    public function test_a_head_enters_the_budget_of_their_own_department_only(): void
    {
        $this->save($this->head, $this->finance, [ExpenseType::idOf('Office') => 10_000_000, ExpenseType::idOf('Transportation & Telecommunication') => ''])
            ->assertSessionHas('success');
        $this->assertEquals(10_000_000, ErpDepartmentBudget::where('department_id', $this->finance->id)->value('amount'));
        $this->assertSame(1, ErpDepartmentBudget::count(), 'an empty amount stores nothing');

        $other = Department::firstOrCreate(['name' => 'Procurement'], ['code' => 'PROC', 'status' => 'active']);
        $this->save($this->head, $other, [ExpenseType::idOf('Office') => 1])->assertForbidden();

        // emptying it again removes the budget
        $this->save($this->head, $this->finance, [ExpenseType::idOf('Office') => '']);
        $this->assertSame(0, ErpDepartmentBudget::count());
    }

    public function test_the_page_shows_budget_spent_and_left_per_expense_type(): void
    {
        ErpDepartmentBudget::create(['department_id' => $this->finance->id, 'year' => 2026, 'expense_type_id' => ExpenseType::idOf('Office'), 'amount' => 10_000_000]);
        $this->spend($this->finance, 'Office', 3_000_000);
        $this->spend($this->finance, 'Office', 9_000_000, 'Draft'); // not spent yet

        $this->actingInProject($this->head)->get(route('erp.department-budgets.index', ['year' => 2026]))->assertOk()
            ->assertSee('Finance · 2026')->assertSee('3.000.000')->assertSee('7.000.000')->assertSee('Simpan Anggaran');
    }

    public function test_finance_staff_and_ceo_look_but_cannot_change_and_others_are_refused(): void
    {
        $staff = $this->makeUser('finance');
        $this->giveDepartment($staff, 'Finance');
        $this->actingInProject($staff)->get(route('erp.department-budgets.index'))->assertOk()->assertSee('Lihat saja')->assertDontSee('Simpan Anggaran');
        $this->save($staff, $this->finance, [ExpenseType::idOf('Office') => 1])->assertForbidden();

        $this->actingInProject($this->makeUser('logistik'))->get(route('erp.department-budgets.index'))->assertForbidden();

        // superadmin may fill any department
        $this->save($this->makeUser('superadmin'), $this->finance, [ExpenseType::idOf('Office') => 5])->assertSessionHas('success');
    }

    public function test_a_non_project_rf_over_or_without_a_budget_is_warned_but_goes_through(): void
    {
        ErpDepartmentBudget::create(['department_id' => $this->finance->id, 'year' => 2026, 'expense_type_id' => ExpenseType::idOf('Office'), 'amount' => 1_000_000]);
        $this->spend($this->finance, 'Office', 800_000);
        $this->approvalLevel(1, $this->makeUser('manager'));

        $owner = $this->makeUser('staff');
        $this->giveDepartment($owner, 'Finance');
        $over = $this->createRfViaHttp($owner, 'non_project', [$this->itemPayload(['unit_cost' => 100_000, 'qty' => 3])], [
            'expense_type_id' => ExpenseType::idOf('Office'), 'rf_date' => '2026-04-01', 'department_id' => $this->finance->id,
        ]);

        $this->get(route('erp.request-form.show', $over))->assertOk()
            ->assertSee('Anggaran Departemen:')->assertSee('sisa Rp 200.000')->assertSee('melebihi anggaran');
        $this->submitRf($owner, $over)->assertSessionHas('success', fn ($m) => str_contains($m, 'melebihi anggaran'));
        $this->assertSame('Submitted', $over->fresh()->status, 'only a warning');

        // a type without any budget
        $none = $this->createRfViaHttp($owner, 'non_project', null, [
            'expense_type_id' => ExpenseType::idOf('Utilities'), 'rf_date' => '2026-04-01', 'department_id' => $this->finance->id,
        ]);
        $this->get(route('erp.request-form.show', $none))->assertOk()->assertSee('belum punya anggaran Utilities 2026');

        // fitting the budget: no warning
        $fits = $this->createRfViaHttp($owner, 'non_project', [$this->itemPayload(['unit_cost' => 10_000, 'qty' => 1])], [
            'expense_type_id' => ExpenseType::idOf('Office'), 'rf_date' => '2026-04-01', 'department_id' => $this->finance->id,
        ]);
        $this->get(route('erp.request-form.show', $fits))->assertOk()->assertDontSee('Anggaran Departemen:');
    }

    public function test_department_spending_shows_the_budget_and_what_is_left(): void
    {
        ErpDepartmentBudget::create(['department_id' => $this->finance->id, 'year' => 2026, 'expense_type_id' => ExpenseType::idOf('Office'), 'amount' => 5_000_000]);
        $this->spend($this->finance, 'Office', 1_500_000);

        $this->actingInProject($this->makeUser('ceo'))->get(route('erp.department-spending.index', ['year' => 2026]))->assertOk()
            ->assertSee('Anggaran')->assertSee('5.000.000')->assertSee('3.500.000');
    }
}
