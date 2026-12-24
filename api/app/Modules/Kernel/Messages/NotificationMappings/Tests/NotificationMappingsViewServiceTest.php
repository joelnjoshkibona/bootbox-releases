<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;

class NotificationMappingsViewServiceTest extends NotificationMappingsTestCase
{
    public function test_can_view_notification_mapping(): void
    {
        $fixture = $this->createNotificationMappingFixture([
            'channel' => 'push',
        ]);

        $response = $this->getJson("/api/notification-mappings/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.notification_action_id', $fixture->notification_action_id)
            ->assertJsonPath('data.channel', 'push')
            // 'action' is the hand-authored relation name on NotificationMappingsModel
            // (not the generator's auto-derived 'notificationAction') — this key
            // staying 'action' in the JSON payload is load-bearing for the frontend.
            ->assertJsonPath('data.action.id', $fixture->notification_action_id);
    }

    public function test_cannot_view_notification_mapping_without_permission(): void
    {
        $fixture = $this->createNotificationMappingFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/notification-mappings/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
