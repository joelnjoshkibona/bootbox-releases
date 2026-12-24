<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

class NotificationSubscriptionsDeleteCheckServiceTest extends NotificationSubscriptionsTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();

        $response = $this->getJson("/api/notification-subscriptions/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
