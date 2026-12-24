<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsDeleteService;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;

/**
 * NotificationActionsDeleteService is real, tested business logic (guards
 * against deleting an action still referenced by mappings or dispatch-log
 * records) but is deliberately NOT routed — see the comment at the top of
 * Routes/api.php: deleting an action_key silently breaks notification
 * dispatch with no runtime error. These tests call the Service directly
 * rather than over HTTP; test_delete_route_is_not_registered below is the
 * regression guard confirming the route stays unregistered.
 */
class NotificationActionsDeleteServiceTest extends NotificationActionsTestCase
{
    public function test_can_delete_notification_action_via_service(): void
    {
        $fixture = $this->createNotificationActionFixture();

        $result = app(NotificationActionsDeleteService::class)->execute([], ['uuid' => $fixture->uuid]);

        $this->assertTrue($result['status']);
        $this->assertSoftDeleted('notification_actions', ['id' => $fixture->id]);
    }

    public function test_delete_blocked_when_mappings_reference_the_action(): void
    {
        $fixture = $this->createNotificationActionFixture();
        NotificationMappingsModel::factory()->create([
            'notification_action_id' => $fixture->id,
        ]);

        $result = app(NotificationActionsDeleteService::class)->execute([], ['uuid' => $fixture->uuid]);

        $this->assertFalse($result['status']);
        $this->assertEquals(422, $result['code']);
        $this->assertDatabaseHas('notification_actions', ['id' => $fixture->id, 'deleted_at' => null]);
    }

    public function test_delete_blocked_when_notification_log_records_reference_the_action(): void
    {
        $fixture = $this->createNotificationActionFixture();
        NotificationsModel::factory()->create([
            'notification_action_id' => $fixture->id,
        ]);

        $result = app(NotificationActionsDeleteService::class)->execute([], ['uuid' => $fixture->uuid]);

        $this->assertFalse($result['status']);
        $this->assertEquals(422, $result['code']);
        $this->assertDatabaseHas('notification_actions', ['id' => $fixture->id, 'deleted_at' => null]);
    }

    public function test_delete_route_is_not_registered(): void
    {
        $fixture = $this->createNotificationActionFixture();

        $response = $this->deleteJson("/api/notification-actions/{$fixture->uuid}/delete");

        $response->assertStatus(404);
    }
}
