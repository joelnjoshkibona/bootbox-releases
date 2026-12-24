<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

class NotificationActionsViewServiceTest extends NotificationActionsTestCase
{
    public function test_can_view_notification_action(): void
    {
        $fixture = $this->createNotificationActionFixture();

        $response = $this->getJson("/api/notification-actions/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.action_key', $fixture->action_key);
    }

    public function test_cannot_view_notification_action_without_permission(): void
    {
        $fixture = $this->createNotificationActionFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/notification-actions/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
