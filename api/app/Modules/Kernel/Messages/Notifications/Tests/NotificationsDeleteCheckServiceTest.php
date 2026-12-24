<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

class NotificationsDeleteCheckServiceTest extends NotificationsTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        // Notification log records have no downstream FK children — always
        // safe to delete.
        $fixture = $this->createNotificationFixture();

        $response = $this->getJson("/api/notifications/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
