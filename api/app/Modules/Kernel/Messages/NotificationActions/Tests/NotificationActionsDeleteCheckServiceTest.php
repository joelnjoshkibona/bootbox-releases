<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsDeleteCheckService;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;

/**
 * NotificationActionsDeleteCheckService is real, tested business logic but
 * is deliberately NOT routed — see the comment at the top of Routes/api.php.
 * These tests call the Service directly rather than over HTTP;
 * test_delete_check_route_is_not_registered below is the regression guard
 * confirming the route stays unregistered.
 */
class NotificationActionsDeleteCheckServiceTest extends NotificationActionsTestCase
{
    public function test_delete_check_reports_blocking_mapping_relationship(): void
    {
        $fixture = $this->createNotificationActionFixture();
        NotificationMappingsModel::factory()->create([
            'notification_action_id' => $fixture->id,
        ]);

        $result = app(NotificationActionsDeleteCheckService::class)->execute(['uuid' => $fixture->uuid]);

        $this->assertTrue($result['status']);
        $this->assertFalse($result['data']['can_delete']);
        $names = collect($result['data']['relationships'])->pluck('name');
        $this->assertTrue($names->contains('mappings'));
    }

    public function test_delete_check_route_is_not_registered(): void
    {
        $fixture = $this->createNotificationActionFixture();

        $response = $this->getJson("/api/notification-actions/{$fixture->uuid}/delete/check");

        $response->assertStatus(404);
    }
}
