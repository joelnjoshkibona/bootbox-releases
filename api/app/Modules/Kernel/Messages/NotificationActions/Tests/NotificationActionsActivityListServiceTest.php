<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

class NotificationActionsActivityListServiceTest extends NotificationActionsTestCase
{
    public function test_can_view_notification_action_activity_history(): void
    {
        $fixture = $this->createNotificationActionFixture();

        $response = $this->getJson("/api/notification-actions/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }

    public function test_activity_history_records_the_edit(): void
    {
        $fixture = $this->createNotificationActionFixture([
            'label' => 'Pre-Edit Label',
        ]);

        $this->putJson("/api/notification-actions/{$fixture->uuid}/edit", [
            'label' => 'Post-Edit Label',
        ])->assertStatus(200);

        $response = $this->getJson("/api/notification-actions/{$fixture->uuid}/activity");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $actions = collect($response->json('data'))->pluck('action');
        $this->assertTrue($actions->contains('update'));
    }
}
