<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;

/**
 * Unlike other modules' DeleteCheckServiceTest, this module does NOT expose
 * delete/check over HTTP — see NotificationMappingsDeleteServiceTest's
 * docblock for the full rationale. This suite asserts the route 404s rather
 * than testing the service as a real endpoint.
 */
class NotificationMappingsDeleteCheckServiceTest extends NotificationMappingsTestCase
{
    public function test_delete_check_route_is_not_registered(): void
    {
        $mapping = NotificationMappingsModel::factory()->create();

        $response = $this->getJson("/api/notification-mappings/{$mapping->uuid}/delete/check");

        $response->assertStatus(404);
    }
}
