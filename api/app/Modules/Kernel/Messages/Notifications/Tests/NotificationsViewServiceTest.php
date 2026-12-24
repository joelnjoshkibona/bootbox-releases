<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

class NotificationsViewServiceTest extends NotificationsTestCase
{
    public function test_can_view_notification(): void
    {
        $fixture = $this->createNotificationFixture();

        $response = $this->getJson("/api/notifications/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.recipient_user_id', $fixture->recipient_user_id);
    }

    public function test_cannot_view_notification_without_permission(): void
    {
        $fixture = $this->createNotificationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/notifications/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
