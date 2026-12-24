<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

class NotificationActionsListServiceTest extends NotificationActionsTestCase
{
    public function test_can_list_notification_actions(): void
    {
        $f1 = $this->createNotificationActionFixture();
        $f2 = $this->createNotificationActionFixture();
        $f3 = $this->createNotificationActionFixture();

        $response = $this->getJson('/api/notification-actions/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_notification_actions_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/notification-actions/list');

        $response->assertStatus(403);
    }

    public function test_bulk_action_route_is_not_registered(): void
    {
        // Bulk-deleting/bulk-editing notification action definitions is
        // exactly the class of dangerous operation this module's design
        // already avoids for single-record create/delete — see the comment
        // at the top of Routes/api.php. The generator's default bulk-action
        // route must not survive here.
        $response = $this->postJson('/api/notification-actions/bulk-action', [
            'action' => 'noop',
            'mode' => 'ids',
        ]);

        $response->assertStatus(404);
    }
}
