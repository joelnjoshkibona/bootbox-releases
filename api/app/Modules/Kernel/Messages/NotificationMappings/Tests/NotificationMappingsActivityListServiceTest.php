<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

class NotificationMappingsActivityListServiceTest extends NotificationMappingsTestCase
{
    public function test_can_view_notification_mapping_activity_history(): void
    {
        $fixture = $this->createNotificationMappingFixture();

        $response = $this->getJson("/api/notification-mappings/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
