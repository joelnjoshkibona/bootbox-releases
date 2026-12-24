<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

class NotificationSubscriptionsActivityListServiceTest extends NotificationSubscriptionsTestCase
{
    public function test_can_view_notification_subscription_activity_history(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();

        $response = $this->getJson("/api/notification-subscriptions/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
