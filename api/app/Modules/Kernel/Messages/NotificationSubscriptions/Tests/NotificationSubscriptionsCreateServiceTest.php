<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * NotificationSubscriptionsCreateService layers real business rules on top
 * of the generic generated shape: create only succeeds for a
 * NotificationAction with is_subscribable=true, (notification_action_id,
 * subscriber_type, subscriber_id) is unique, and subscriber_type is
 * polymorphic ('user' | 'role') with the subscriber required to actually
 * exist in the matching table. Ported from the pre-split
 * NotificationSubscriptionsCrudTest.
 */
class NotificationSubscriptionsCreateServiceTest extends NotificationSubscriptionsTestCase
{
    private function createAction(string $key, bool $isSubscribable): NotificationActionsModel
    {
        return NotificationActionsModel::create([
            'action_key' => $key,
            'label' => 'Label '.$key,
            'module' => 'Test',
            'is_active' => true,
            'is_subscribable' => $isSubscribable,
            'created_by_id' => UsersModel::SYSTEM,
        ]);
    }

    public function test_can_create_notification_subscription_for_user_subscriber(): void
    {
        $action = $this->createAction('create.user.subscription.'.uniqid(), true);
        $user = UsersModel::factory()->create();

        $payload = [
            'notification_action_id' => $action->id,
            'subscriber_type' => 'user',
            'subscriber_id' => $user->id,
            'location_id' => null,
            'channels' => ['email', 'inapp'],
            'is_active' => true,
        ];

        $response = $this->postJson('/api/notification-subscriptions/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.notification_action_id', $action->id)
            ->assertJsonPath('data.subscriber_type', 'user')
            ->assertJsonPath('data.subscriber_id', $user->id)
            ->assertJsonPath('data.channels', ['email', 'inapp'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('notification_subscriptions', [
            'notification_action_id' => $action->id,
            'subscriber_type' => 'user',
            'subscriber_id' => $user->id,
            'is_active' => 1,
        ]);
    }

    public function test_can_create_notification_subscription_for_role_subscriber_with_null_location(): void
    {
        // location_id is nullable per the module's documented create payload
        // (README: null location_id means org-wide scope) — regression
        // coverage for a since-fixed NOT-NULL migration bug where any
        // create request that omitted location_id blew up with a MySQL
        // "Column 'location_id' cannot be null" error instead of the
        // graceful validation the CreateService rules promise.
        $action = $this->createAction('create.role.subscription.'.uniqid(), true);
        $role = RolesModel::find(RolesModel::DEVELOPER);
        $this->assertNotNull($role, 'Seeded DEVELOPER role must exist.');

        $payload = [
            'notification_action_id' => $action->id,
            'subscriber_type' => 'role',
            'subscriber_id' => (int) $role->id,
        ];

        $response = $this->postJson('/api/notification-subscriptions/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.subscriber_type', 'role')
            ->assertJsonPath('data.subscriber_id', (int) $role->id)
            ->assertJsonPath('data.location_id', null);

        $this->assertDatabaseHas('notification_subscriptions', [
            'notification_action_id' => $action->id,
            'subscriber_type' => 'role',
            'subscriber_id' => $role->id,
            'location_id' => null,
        ]);
    }

    public function test_create_rejects_duplicate_subscription_for_same_action_and_subscriber(): void
    {
        $action = $this->createAction('duplicate.subscription.'.uniqid(), true);
        $user = UsersModel::factory()->create();

        $payload = [
            'notification_action_id' => $action->id,
            'subscriber_type' => 'user',
            'subscriber_id' => $user->id,
        ];

        $this->postJson('/api/notification-subscriptions/create', $payload)->assertStatus(201);

        // NotificationSubscriptionsCreateService wraps this business rule in
        // an ApplicationException, which the service's catch block turns
        // into Helpers::error(..., 422, ...) — the uniqueness rule is
        // enforced in code, not via a "unique:" validator rule, but the
        // response is still a 422 validation-style error, not a 500.
        $response = $this->postJson('/api/notification-subscriptions/create', $payload);

        $response->assertStatus(422)
            ->assertJson(['status' => false])
            ->assertJsonFragment(['message' => 'A subscription already exists for this action and subscriber.']);

        $this->assertSame(
            1,
            NotificationSubscriptionsModel::where('notification_action_id', $action->id)
                ->where('subscriber_type', 'user')
                ->where('subscriber_id', $user->id)
                ->count()
        );
    }

    public function test_create_rejects_action_that_is_not_subscribable(): void
    {
        $action = $this->createAction('non.subscribable.rejected.'.uniqid(), false);
        $user = UsersModel::factory()->create();

        $response = $this->postJson('/api/notification-subscriptions/create', [
            'notification_action_id' => $action->id,
            'subscriber_type' => 'user',
            'subscriber_id' => $user->id,
        ]);

        $response->assertStatus(422)
            ->assertJson(['status' => false])
            ->assertJsonFragment(['message' => 'This notification action does not allow subscriptions.']);

        $this->assertDatabaseMissing('notification_subscriptions', [
            'notification_action_id' => $action->id,
        ]);
    }

    public function test_create_rejects_subscriber_id_that_does_not_exist_for_type(): void
    {
        $action = $this->createAction('missing.subscriber.rejected.'.uniqid(), true);

        $response = $this->postJson('/api/notification-subscriptions/create', [
            'notification_action_id' => $action->id,
            'subscriber_type' => 'user',
            'subscriber_id' => 999999999,
        ]);

        $response->assertStatus(422)
            ->assertJson(['status' => false])
            ->assertJsonFragment(['message' => 'Selected user does not exist.']);

        $this->assertDatabaseMissing('notification_subscriptions', [
            'notification_action_id' => $action->id,
        ]);
    }

    public function test_cannot_create_notification_subscription_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/notification-subscriptions/create', []);

        $response->assertStatus(403);
    }
}
