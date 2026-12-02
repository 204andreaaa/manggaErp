<?php

namespace Tests\Feature\Erp\Kasbon;

use App\Models\ExpenseType;
use Tests\ErpTestCase;

/** Master Jenis Biaya: superadmin only, in-use types are only deactivated, OTHER is locked. */
class ExpenseTypeTest extends ErpTestCase
{
    use KasbonFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpKasbonWorld();
    }

    private function superadmin()
    {
        return $this->actingInProject($this->makeUser('superadmin'));
    }

    public function test_starts_with_the_seven_types_the_forms_used(): void
    {
        $this->assertSame(
            ['Personnel', 'Materials', 'Materials-Subcon', 'Transportation & Telecommunication', 'Office', 'Utilities', 'Other Expense'],
            ExpenseType::orderBy('id')->pluck('name')->all()
        );
        $this->assertSame('Other Expense', ExpenseType::nameOf(ExpenseType::otherId()));
    }

    public function test_only_the_superadmin_manages_the_list(): void
    {
        $this->actingInProject($this->makeUser('admin'));
        $this->get(route('erp.expense-types.index'))->assertForbidden();
        $this->post(route('erp.expense-types.store'), ['code' => 'X', 'name' => 'X', 'status' => 'active'])->assertForbidden();

        $this->superadmin();
        $this->get(route('erp.expense-types.index'))->assertOk()->assertSee('Materials-Subcon');
    }

    public function test_superadmin_adds_and_renames_a_type_and_records_keep_it(): void
    {
        $this->superadmin();
        $this->post(route('erp.expense-types.store'), ['code' => 'it_software', 'name' => 'IT / Software', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $type = ExpenseType::where('code', 'IT_SOFTWARE')->firstOrFail();

        $this->post(route('erp.expense-types.store'), ['code' => 'IT_SOFTWARE', 'name' => 'Lain', 'status' => 'active'])
            ->assertSessionHasErrors('code');

        $office = ExpenseType::find($this->typeId('Office'));
        $this->put(route('erp.expense-types.update', $office), ['code' => 'OFFICE', 'name' => 'Office & ATK', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Office & ATK', $this->monthly->budgetPlanDetails()->where('expense_type_id', $office->id)->first()->expense_type);
        $this->assertNotNull($type);
    }

    public function test_a_type_in_use_cannot_be_deleted_only_deactivated(): void
    {
        $this->superadmin();
        $office = ExpenseType::find($this->typeId('Office'));

        $this->delete(route('erp.expense-types.destroy', $office))->assertSessionHas('error');
        $this->assertNotNull($office->fresh());

        $this->put(route('erp.expense-types.update', $office), ['code' => 'OFFICE', 'name' => 'Office', 'status' => 'inactive'])
            ->assertSessionHasNoErrors();
        $this->assertSame('inactive', $office->fresh()->status);

        $utilities = ExpenseType::find($this->typeId('Utilities'));
        $this->delete(route('erp.expense-types.destroy', $utilities))->assertSessionHas('success');
        $this->assertNull($utilities->fresh());
    }

    public function test_other_expense_keeps_its_code_and_stays_active_but_may_be_renamed(): void
    {
        $this->superadmin();
        $other = ExpenseType::find(ExpenseType::otherId());

        $this->put(route('erp.expense-types.update', $other), ['code' => 'LAIN', 'name' => 'Other Expense', 'status' => 'active'])->assertSessionHas('error');
        $this->put(route('erp.expense-types.update', $other), ['code' => 'OTHER', 'name' => 'Other Expense', 'status' => 'inactive'])->assertSessionHas('error');
        $this->delete(route('erp.expense-types.destroy', $other))->assertSessionHas('error');
        $this->assertSame(['OTHER', 'active'], [$other->fresh()->code, $other->fresh()->status]);

        $this->put(route('erp.expense-types.update', $other), ['code' => 'OTHER', 'name' => 'Biaya Lain-lain', 'status' => 'active'])
            ->assertSessionHasNoErrors();

        // the kasbon rule follows the code, not the name
        $kasbon = $this->paidKasbon('Biaya Lain-lain', 1000000);
        $this->declarationWithAdvance($kasbon, ['Office' => 400000, 'Personnel' => 100000])->assertSessionHasNoErrors();
    }

    public function test_an_inactive_type_is_not_offered_on_new_forms(): void
    {
        ExpenseType::find($this->typeId('Personnel'))->update(['status' => 'inactive']);

        $this->actingInProject($this->requester);
        $this->get(route('erp.advance-requests.create'))->assertOk()->assertSee('Office')->assertDontSee('Personnel');

        // a kasbon line for it is ignored, so the form has nothing to save
        $this->postKasbon(['Personnel' => 1000])->assertSessionHasErrors('lines');
    }

    public function test_detail_cannot_pick_an_inactive_type_but_keeps_its_own_on_edit(): void
    {
        $this->actingInProject($this->makeUser('superadmin'));
        $office = $this->detail('Office');
        ExpenseType::find($this->typeId('Office'))->update(['status' => 'inactive']);
        ExpenseType::find($this->typeId('Utilities'))->update(['status' => 'inactive']);

        $this->post(route('erp.monthly-budget-plans.budget-plan-details.store', $this->monthly), [
            'expense_type_id' => $this->typeId('Utilities'), 'amount' => 1,
        ])->assertSessionHasErrors('expense_type_id');

        $this->put(route('erp.budget-plan-details.update', $office), [
            'expense_type_id' => $this->typeId('Office'), 'amount' => 50000000,
        ])->assertSessionHasNoErrors();
    }
}
