<?php

namespace Tests\Feature\Erp\RequestForm;

use App\Models\Notification;
use Tests\ErpTestCase;

/**
 * A rejected round stops at the rejection (later steps are not shown), and an
 * approver's "waiting for your approval" goes away once they open the RF or act on it.
 */
class RequestFormRejectAndNotificationTest extends ErpTestCase
{
    use RequestFormFixtures;

    private function unreadFor($user, $rf): int
    {
        return Notification::where('user_id', $user->id)->where('reference_type', 'request_form')
            ->where('reference_id', $rf->id)->where('is_read', false)->count();
    }

    /** The approval cards (step titles) rendered on the RF page. */
    private function steps(string $html): array
    {
        preg_match_all('/Step (\d+): /', $html, $m);

        return $m[1];
    }

    public function test_steps_after_a_rejection_are_not_shown(): void
    {
        $first = $this->makeUser('manager');
        $second = $this->makeUser('director');
        $third = $this->makeUser('ceo');
        $this->approvalLevel(1, $first);
        $this->approvalLevel(2, $second);
        $this->approvalLevel(3, $third);
        $user = $this->makeUser('staff');
        $rf = $this->createRfViaHttp($user);
        $this->submitRf($user, $rf);

        $this->approve($first, $this->approvalAt($rf, 1));
        $this->reject($second, $this->approvalAt($rf, 2));
        $this->assertSame('Cancelled', $this->approvalAt($rf, 3)->status, 'kept in the database');

        $html = $this->actingInProject($user)->get(route('erp.request-form.show', $rf))->assertOk()->getContent();
        $this->assertSame(['1', '2'], $this->steps($html), 'step 3 of the rejected round is not shown');

        // the next round shows its full chain again
        $this->submitRf($user, $rf);
        $html = $this->actingInProject($user)->get(route('erp.request-form.show', $rf))->getContent();
        $this->assertSame(['1', '2', '1', '2', '3'], $this->steps($html));
    }

    public function test_the_approver_notification_goes_away_after_opening_or_acting(): void
    {
        $first = $this->makeUser('manager');
        $second = $this->makeUser('director');
        $this->approvalLevel(1, $first);
        $this->approvalLevel(2, $second);
        $user = $this->makeUser('staff');
        $rf = $this->createRfViaHttp($user);
        $this->submitRf($user, $rf);

        // opening the RF reads it
        $this->assertSame(1, $this->unreadFor($first, $rf));
        $this->actingInProject($first)->get(route('erp.request-form.show', $rf))->assertOk();
        $this->assertSame(0, $this->unreadFor($first, $rf));

        // the superadmin approves step 2 for the director: the director's "waiting" is read too,
        // and the bell list no longer offers the RF to either of them
        $this->approve($first, $this->approvalAt($rf, 1));
        $this->assertSame(1, $this->unreadFor($second, $rf));
        $admin = $this->makeUser('superadmin');
        $this->approve($admin, $this->approvalAt($rf, 2));
        $this->assertSame(0, $this->unreadFor($second, $rf));
        $this->assertSame(1, $this->unreadFor($user, $rf), 'the requester still gets "RF disetujui"');

        foreach ([$admin, $second] as $who) {
            $ids = collect($this->actingInProject($who)->getJson(route('notifications.index'))->json('notifications'))->pluck('id');
            $this->assertNotContains('rf_appr_'.$rf->id, $ids);
        }
    }

    public function test_lines_can_be_edited_on_the_create_and_edit_pages(): void
    {
        $user = $this->makeUser('staff');
        $rf = $this->createRfViaHttp($user);

        foreach ([route('erp.request-form.create', ['type' => 'non_project']), route('erp.request-form.edit', $rf)] as $url) {
            $html = $this->actingInProject($user)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('btn-edit-line', $html);
            $this->assertStringContainsString('function openEditLine(index)', $html);
        }
    }

    public function test_the_superadmin_bell_only_lists_rfs_waiting_for_them(): void
    {
        $manager = $this->makeUser('manager');
        $this->approvalLevel(1, $manager);
        $user = $this->makeUser('staff');
        $rf = $this->createRfViaHttp($user);
        $this->submitRf($user, $rf);

        $admin = $this->makeUser('superadmin');
        $ids = collect($this->actingInProject($admin)->getJson(route('notifications.index'))->json('notifications'))->pluck('id');
        $this->assertNotContains('rf_appr_'.$rf->id, $ids);
        $ids = collect($this->actingInProject($manager)->getJson(route('notifications.index'))->json('notifications'))->pluck('id');
        $this->assertContains('rf_appr_'.$rf->id, $ids);
    }
}
