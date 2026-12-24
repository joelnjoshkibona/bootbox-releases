<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

class NotificationSubscriptionsListServiceTest extends NotificationSubscriptionsTestCase
{
    public function test_can_list_notification_subscriptions(): void
    {
        $f1 = $this->createNotificationSubscriptionFixture();
        $f2 = $this->createNotificationSubscriptionFixture();
        $f3 = $this->createNotificationSubscriptionFixture();

        $response = $this->getJson('/api/notification-subscriptions/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_null_location_notification_subscription_is_visible_in_list(): void
    {
        // NotificationSubscriptionsListService opts into
        // $locationScopeIncludesNull — a subscription with no location_id
        // ("applies to all locations") must be visible under the default
        // consolidated location filter, not silently excluded by
        // whereIn()'s NULL-never-matches semantics.
        $fixture = $this->createNotificationSubscriptionFixture(['location_id' => null]);

        $response = $this->getJson('/api/notification-subscriptions/list');

        $response->assertStatus(200);

        $uuids = collect($response->json('data.data'))->pluck('uuid');
        $this->assertTrue($uuids->contains($fixture->uuid));
    }

    public function test_foreign_location_notification_subscription_is_still_hidden(): void
    {
        // The NULL-visibility opt-in must not disable location scoping
        // entirely — a subscription with a real location_id outside the
        // developer's accessible location tree stays hidden.
        $fixture = $this->createNotificationSubscriptionFixture(['location_id' => 999999]);

        $response = $this->getJson('/api/notification-subscriptions/list');

        $response->assertStatus(200);

        $uuids = collect($response->json('data.data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($fixture->uuid));
    }

    public function test_cannot_list_notification_subscriptions_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/notification-subscriptions/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/notification-subscriptions/bulk-action', []);

        $response->assertStatus(403);
    }
}
