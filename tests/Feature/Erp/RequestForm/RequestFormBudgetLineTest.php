<?php

namespace Tests\Feature\Erp\RequestForm;

use App\Models\Erp\RequestForm;
use App\Models\ExpenseType;
use Tests\ErpTestCase;

/** An RF picks ONE master expense type; a project line names a WID and one of its Annual Plans. */
class RequestFormBudgetLineTest extends ErpTestCase
{
    use RequestFormFixtures;

    public function test_project_line_keeps_the_annual_plan_of_its_wid(): void
    {
        $user = $this->makeUser('staff');
        $wid = $this->makeWorkItem();

        $rf = $this->createRfViaHttp($user, 'project', [$this->itemPayload(['wid' => $wid->wid_code])]);

        $item = $rf->items()->first();
        $this->assertSame(['Jakarta', 'Fiber Optic', null], [$item->area, $item->work_type, $item->work_subtype]);
        $this->assertSame('Materials', $rf->expense_type_name);
    }

    public function test_project_line_must_name_an_existing_annual_plan_of_its_wid(): void
    {
        $user = $this->makeUser('staff');
        $wid = $this->makeWorkItem();
        $store = fn (array $item) => $this->actingInProject($user)
            ->post(route('erp.request-form.store'), $this->rfPayload('project', [$this->itemPayload(array_merge(['wid' => $wid->wid_code], $item))]));

        $store(['area' => null, 'work_type' => null])->assertSessionHasErrors('items.0.area');
        $store(['area' => 'Bandung'])->assertSessionHasErrors('items.0.area');
        $this->assertSame(0, RequestForm::count());
    }

    public function test_one_active_expense_type_is_required(): void
    {
        $user = $this->makeUser('staff');
        $this->giveDepartment($user);
        $post = fn (array $over) => $this->actingInProject($user)
            ->post(route('erp.request-form.store'), $this->rfPayload('non_project', null, $over + ['department_id' => \App\Models\Department::forUser($user)->id]));

        $post(['expense_type_id' => null])->assertSessionHasErrors('expense_type_id');
        ExpenseType::where('name', 'Personnel')->firstOrFail()->update(['status' => 'inactive']);
        $post(['expense_type_id' => ExpenseType::idOf('Personnel')])->assertSessionHasErrors('expense_type_id');
        $this->assertSame(0, RequestForm::count());

        $this->actingInProject($user)->get(route('erp.request-form.create', ['type' => 'non_project']))
            ->assertOk()->assertSee('Office')->assertDontSee('>Personnel<', false);
    }

    public function test_editing_keeps_a_type_that_was_deactivated_later(): void
    {
        $user = $this->makeUser('staff');
        $rf = $this->createRfViaHttp($user, 'non_project', null, ['expense_type_id' => ExpenseType::idOf('Utilities')]);
        ExpenseType::where('name', 'Utilities')->firstOrFail()->update(['status' => 'inactive']);

        $this->actingInProject($user)->get(route('erp.request-form.edit', $rf))->assertOk()->assertSee('Utilities');
        $payload = $this->rfPayload('non_project', [$this->itemPayload()], [
            'expense_type_id' => ExpenseType::idOf('Utilities'),
            'department_id' => $rf->department_id,
        ]);
        $this->put(route('erp.request-form.update', $rf), $payload)->assertSessionHasNoErrors();
        $this->assertSame(ExpenseType::idOf('Utilities'), (int) $rf->fresh()->expense_type_id);
    }
}
