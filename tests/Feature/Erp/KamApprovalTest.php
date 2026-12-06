<?php

namespace Tests\Feature\Erp;

use App\Models\Erp\ErpApprovalConfig;
use App\Models\Erp\ErpBudgetCustomer;
use App\Models\Erp\ErpCustomer;
use App\Models\Erp\ErpWorkItem;
use App\Models\Erp\RequestForm;
use App\Models\Role;
use App\Models\User;
use Tests\ErpTestCase;
use Tests\Feature\Erp\RequestForm\RequestFormFixtures;

/**
 * A "KAM Customer" approval step goes to the KAM of the document's customer, to
 * the admin role when the customer has no KAM, and is skipped for non project.
 */
class KamApprovalTest extends ErpTestCase
{
    use RequestFormFixtures;

    private User $kam;

    private User $finance;

    private ErpWorkItem $wid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kam = $this->makeUser('staff', [], ['name' => 'Kam Andi']);
        $this->finance = $this->makeUser('finance');
        $this->wid = $this->makeWorkItem('WID-KAM-001');
        $this->linkCustomer($this->kam->id);

        $this->approvalLevel(1, null, null, ['name' => 'KAM Approval', 'use_customer_kam' => true, 'is_project' => 1]);
        $this->approvalLevel(2, $this->finance);
    }

    /** Gives the WID's code project a customer (with this KAM) through a customer share. */
    private function linkCustomer(?int $kamId): ErpCustomer
    {
        $sub = $this->wid->subProject;
        $customer = ErpCustomer::create(['customer_code' => 'C'.$sub->id.($kamId ?? 'X'), 'name' => 'PT Customer', 'kam_user_id' => $kamId, 'status' => 'active']);
        $share = ErpBudgetCustomer::create(['budget_parent_id' => $sub->budget_parent_id, 'customer_id' => $customer->id, 'allocated_budget' => 0, 'remaining_budget' => 0]);
        $sub->update(['budget_customer_id' => $share->id]);

        return $customer;
    }

    private function projectRf(User $owner): RequestForm
    {
        return $this->createRfViaHttp($owner, 'project', [$this->itemPayload(['wid' => 'WID-KAM-001'])], ['project_code' => $this->wid->subProject->sub_project_code]);
    }

    public function test_a_project_rf_goes_first_to_the_kam_of_its_customer(): void
    {
        $owner = $this->makeUser('staff_project');
        $rf = $this->projectRf($owner);

        $this->submitRf($owner, $rf)->assertSessionHas('success');

        $step = $this->approvalAt($rf->fresh(), 1);
        $this->assertSame($this->kam->id, (int) $step->assigned_to_user_id);
        $this->assertSame('Pending', $step->status);

        // the KAM approves, then it moves to Finance
        $this->approve($this->kam, $step)->assertSessionHas('success');
        $this->assertSame('Pending', $this->approvalAt($rf->fresh(), 2)->status);
    }

    public function test_a_customer_without_kam_sends_the_step_to_the_admin_role(): void
    {
        $this->linkCustomer(null);
        $admin = $this->makeUser('admin');
        $owner = $this->makeUser('staff_project');
        $rf = $this->projectRf($owner);

        $this->submitRf($owner, $rf)->assertSessionHas('success');

        $step = $this->approvalAt($rf->fresh(), 1);
        $this->assertNull($step->assigned_to_user_id);
        $this->assertSame(Role::where('slug', 'admin')->value('id'), (int) $step->assigned_to_role_id);

        $this->approve($admin, $step)->assertSessionHas('success');
    }

    public function test_a_non_project_rf_skips_the_kam_step(): void
    {
        // a KAM step for every RF type: still nothing to send for a non project RF
        ErpApprovalConfig::where('use_customer_kam', true)->update(['is_project' => null]);
        $owner = $this->makeUser('staff');
        $rf = $this->createRfViaHttp($owner, 'non_project');

        $this->submitRf($owner, $rf)->assertSessionHas('success');

        $levels = $rf->fresh()->currentApprovals()->orderBy('level')->get();
        $this->assertSame([2], $levels->pluck('level')->all());
        $this->assertSame('Pending', $levels->first()->status);
    }

    public function test_the_kam_step_is_set_in_approval_config_and_only_for_documents_with_a_customer(): void
    {
        $this->actingInProject($this->makeUser('superadmin'));

        $this->post(route('erp.approval-configs.store'), [
            'record_type' => 'advance_request', 'level' => 9, 'name' => 'KAM', 'assign_type' => 'kam',
        ])->assertSessionHasNoErrors();
        $config = ErpApprovalConfig::where('record_type', 'advance_request')->where('level', 9)->firstOrFail();
        $this->assertTrue($config->use_customer_kam);
        $this->assertNull($config->user_id);

        $this->post(route('erp.approval-configs.store'), [
            'record_type' => 'payment_advice', 'level' => 9, 'name' => 'KAM', 'assign_type' => 'kam',
        ])->assertSessionHasErrors('assign_type');

        $this->get(route('erp.approval-configs.index'))->assertOk()->assertSee('KAM Customer');
    }

    public function test_the_defaults_command_puts_the_kam_step_at_level_one(): void
    {
        ErpApprovalConfig::query()->delete();
        $this->approvalLevel(1, $this->finance, null, ['name' => 'Procurement Review']);
        ErpApprovalConfig::create(['record_type' => 'advance_request', 'level' => 1, 'name' => 'KAM Approval', 'user_id' => $this->finance->id]);
        ErpApprovalConfig::create(['record_type' => 'advance_request', 'level' => 2, 'name' => 'Director', 'user_id' => $this->finance->id]);

        $this->artisan('erp:approval-kam-defaults')->assertSuccessful();
        $this->assertSame(0, ErpApprovalConfig::where('use_customer_kam', true)->count(), 'preview only');

        $this->artisan('erp:approval-kam-defaults', ['--execute' => true])->assertSuccessful();

        $rf = ErpApprovalConfig::where('record_type', 'request_form')->orderBy('level')->get();
        $this->assertSame([[1, true], [2, false]], $rf->map(fn ($c) => [$c->level, $c->use_customer_kam])->all());
        $this->assertSame(1, (int) $rf->first()->is_project, 'Project only');

        $kasbon = ErpApprovalConfig::where('record_type', 'advance_request')->orderBy('level')->get();
        $this->assertSame([[1, true], [2, false]], $kasbon->map(fn ($c) => [$c->level, $c->use_customer_kam])->all(), 'the KAM-named level 1 is converted');
        $this->assertSame(0, ErpApprovalConfig::where('record_type', 'purchase_order')->count(), 'no PO flow: nothing added');

        // running it again changes nothing
        $this->artisan('erp:approval-kam-defaults', ['--execute' => true])->assertSuccessful();
        $this->assertSame(2, ErpApprovalConfig::where('record_type', 'request_form')->count());
    }

    public function test_a_new_customer_needs_a_kam(): void
    {
        $this->actingInProject($this->finance)
            ->post(route('erp.customers.store'), ['customer_code' => 'NOKAM', 'name' => 'Tanpa KAM', 'status' => 'active'])
            ->assertSessionHasErrors('kam_user_id');
    }
}
