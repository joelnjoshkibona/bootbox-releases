<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

class NotificationMappingsListServiceTest extends NotificationMappingsTestCase
{
    public function test_can_list_notification_mappings(): void
    {
        $this->createNotificationMappingFixture();
        $this->createNotificationMappingFixture();
        $this->createNotificationMappingFixture();

        $response = $this->getJson('/api/notification-mappings/list');

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        // Seeded by NotificationMappingsSeeder: actions 1-4, each mapped to
        // the "email" channel (see NotificationMappingsSeederData.json).
        $channels = collect($response->json('data.data'))->pluck('channel');
        $this->assertTrue($channels->contains('email'));
        $this->assertGreaterThanOrEqual(4, count($response->json('data.data')));
    }

    public function test_cannot_list_notification_mappings_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/notification-mappings/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/notification-mappings/bulk-action', []);

        $response->assertStatus(403);
    }
}
