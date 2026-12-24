<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

class NotificationSubscriptionsDeleteServiceTest extends NotificationSubscriptionsTestCase
{
    public function test_can_delete_notification_subscription(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();

        $response = $this->deleteJson("/api/notification-subscriptions/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('notification_subscriptions', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_notification_subscription_without_permission(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/notification-subscriptions/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
