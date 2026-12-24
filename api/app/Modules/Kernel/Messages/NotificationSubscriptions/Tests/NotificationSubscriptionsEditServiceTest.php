<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * NotificationSubscriptionsEditService::validateData() is deliberately
 * narrower than Create — it only declares `channels` and `is_active`.
 * notification_action_id/subscriber_type/subscriber_id/location_id are
 * immutable by omission: Laravel's validate() strips any input key not
 * covered by a rule, so attempts to change those fields via the edit
 * payload are silently dropped, not rejected. Ported from the pre-split
 * NotificationSubscriptionsCrudTest.
 */
class NotificationSubscriptionsEditServiceTest extends NotificationSubscriptionsTestCase
{
    public function test_can_edit_notification_subscription_channels_and_active_flag(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture([
            'channels' => ['email'],
            'is_active' => true,
        ]);

        $response = $this->putJson("/api/notification-subscriptions/{$fixture->uuid}/edit", [
            'channels' => ['sms', 'push'],
            'is_active' => false,
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.channels', ['sms', 'push'])
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('notification_subscriptions', [
            'uuid' => $fixture->uuid,
            'is_active' => 0,
        ]);

        $fresh = NotificationSubscriptionsModel::find($fixture->id);
        $this->assertSame(['sms', 'push'], $fresh->channels);
    }

    public function test_edit_silently_ignores_attempts_to_change_action_and_subscriber(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();
        $otherAction = NotificationActionsModel::create([
            'action_key' => 'edit.ignored.action.'.uniqid(),
            'label' => 'Edit Ignored Action',
            'module' => 'Test',
            'is_active' => true,
            'is_subscribable' => true,
            'created_by_id' => UsersModel::SYSTEM,
        ]);

        $response = $this->putJson("/api/notification-subscriptions/{$fixture->uuid}/edit", [
            'notification_action_id' => $otherAction->id,
            'subscriber_type' => 'role',
            'subscriber_id' => 999999,
            'is_active' => false,
        ]);

        // The edit itself succeeds (is_active does get updated)...
        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.is_active', false);

        // ...but the immutable fields are untouched, because
        // NotificationSubscriptionsEditService's validateData() rules only
        // declare 'channels' and 'is_active' — Laravel's validate() drops
        // any key not covered by a rule, so the attempted overrides never
        // reach $model->update().
        $this->assertDatabaseHas('notification_subscriptions', [
            'uuid' => $fixture->uuid,
            'notification_action_id' => $fixture->notification_action_id,
            'subscriber_type' => $fixture->subscriber_type,
            'subscriber_id' => $fixture->subscriber_id,
        ]);
    }

    public function test_cannot_edit_notification_subscription_without_permission(): void
    {
        $fixture = $this->createNotificationSubscriptionFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/notification-subscriptions/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
