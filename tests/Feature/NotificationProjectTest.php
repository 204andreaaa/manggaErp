<?php

namespace Tests\Feature;

use App\Helpers\NotificationHelper;
use App\Models\Notification;
use App\Models\Project;
use Tests\ErpTestCase;

/** The bell only shows the notifications of the PT (project) that is open. */
class NotificationProjectTest extends ErpTestCase
{
    public function test_notifications_belong_to_the_open_pt(): void
    {
        $user = $this->makeUser('finance');
        $other = Project::create(['name' => 'Imprima', 'legal_name' => 'PT Intertel Media Prima', 'db_name' => 'mangga_test_unused_'.uniqid(), 'is_active' => true]);

        // raised while working in this PT: stamped with it
        session(['project_id' => $this->project->id]);
        NotificationHelper::send($user->id, 'info', 'Dari PT ini', 'x', '/', 'payment_advice_detail', 7);
        $this->assertSame($this->project->id, Notification::where('title', 'Dari PT ini')->value('project_id'));

        Notification::create(['user_id' => $user->id, 'project_id' => $other->id, 'type' => 'info', 'title' => 'Dari PT lain', 'reference_type' => 'payment_advice_detail', 'reference_id' => 7, 'is_read' => false]);
        Notification::create(['user_id' => $user->id, 'project_id' => null, 'type' => 'info', 'title' => 'Notif lama tanpa PT', 'is_read' => false]);

        $titles = collect($this->actingInProject($user)->getJson(route('notifications.index'))->json('notifications'))->pluck('title');
        $this->assertContains('Dari PT ini', $titles);
        $this->assertContains('Notif lama tanpa PT', $titles);
        $this->assertNotContains('Dari PT lain', $titles);

        // the same document id in another PT is a different document: marking read stays in this PT
        NotificationHelper::markAsReadByReference('info', 'payment_advice_detail', 7);
        $this->assertTrue(Notification::where('title', 'Dari PT ini')->value('is_read'));
        $this->assertFalse(Notification::where('title', 'Dari PT lain')->value('is_read'));

        $this->actingInProject($user)->postJson(route('notifications.mark_all_read'))->assertOk();
        $this->assertFalse(Notification::where('title', 'Dari PT lain')->value('is_read'));
        $this->assertTrue(Notification::where('title', 'Notif lama tanpa PT')->value('is_read'));
    }
}
