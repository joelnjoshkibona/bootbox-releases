<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated NotificationSubscriptions test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class NotificationSubscriptionsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    /**
     * NOTE: the generator's own default fixture omitted `subscriber_id`
     * entirely and set `subscriber_type` to a non-domain value ('U1', 'U2',
     * ...). `subscriber_id` has no DB default and is NOT NULL (see the
     * create_notification_subscriptions_table migration), so every fixture
     * call failed with a database-level NOT NULL violation before this fix.
     * Corrected to a real, domain-valid ('user', <existing user id>) pair —
     * every fixture call creates its own fresh NotificationActionsModel, so
     * the (notification_action_id, subscriber_type, subscriber_id) unique
     * constraint is never at risk of collision even with a fixed subscriber.
     */
    protected function createNotificationSubscriptionFixture(array $overrides = []): NotificationSubscriptionsModel
    {
        return NotificationSubscriptionsModel::create(array_merge([
            'notification_action_id' => NotificationActionsModel::factory()->create(['is_subscribable' => true])->id,
            'subscriber_type' => 'user',
            'subscriber_id' => UsersModel::DEVELOPER,
            'location_id' => null,
            'channels' => ['test'],
            'is_active' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
