<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

class NotificationSubscriptionsViewServiceTest extends NotificationSubscriptionsTestCase
{
    public function test_can_view_notification_subscription(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();

        $response = $this->getJson("/api/notification-subscriptions/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.notification_action_id', $fixture->notification_action_id);
    }

    public function test_cannot_view_notification_subscription_without_permission(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/notification-subscriptions/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
