<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;

/**
 * Unlike other modules' DeleteServiceTest, this module does NOT expose
 * delete over HTTP — Routes/api.php deliberately omits it (see the comment
 * at the top of that file): removing a mapping silently breaks its
 * notification flow (NotificationDispatchService still "succeeds" but
 * nothing actually sends, with no error raised), so the intended way to
 * disable one is PUT .../edit with is_active=false. The Controller/Service
 * for delete still exists (deleteNotificationMappings /
 * NotificationMappingsDeleteService) but is simply never wired to a route,
 * so this suite asserts it 404s rather than testing it as a real endpoint.
 */
class NotificationMappingsDeleteServiceTest extends NotificationMappingsTestCase
{
    public function test_delete_route_is_not_registered(): void
    {
        $mapping = NotificationMappingsModel::factory()->create();

        $response = $this->deleteJson("/api/notification-mappings/{$mapping->uuid}/delete");

        $response->assertStatus(404);
    }
}
