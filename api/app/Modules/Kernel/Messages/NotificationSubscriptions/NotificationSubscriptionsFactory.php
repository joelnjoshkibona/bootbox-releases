<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NotificationSubscriptionsModel>
 */
class NotificationSubscriptionsFactory extends Factory
{
    protected $model = NotificationSubscriptionsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The notification_subscriptions.uuid column relies on a DB-level
            // default expression (see the create_notification_subscriptions_table
            // migration), which Eloquent's create() does not read back without
            // an explicit refresh(). Setting it here means factory-created
            // models have a working uuid immediately.
            'uuid' => (string) Str::uuid(),
            // NotificationActionsModel has no factory of its own (no
            // newFactory() override), so a fresh, always-subscribable
            // action is created inline here. A distinct action_key per
            // call also means factory-created subscriptions never collide
            // with the (notification_action_id, subscriber_type,
            // subscriber_id) unique constraint by default.
            'notification_action_id' => fn () => NotificationActionsModel::create([
                'action_key' => 'test.action.'.Str::uuid(),
                'label' => 'Test Action '.fake()->unique()->word(),
                'module' => 'Test',
                'is_active' => true,
                'is_subscribable' => true,
                'created_by_id' => UsersModel::SYSTEM,
            ])->id,
            'subscriber_type' => 'user',
            'subscriber_id' => UsersModel::factory(),
            // Location 1 (ORGANIZATION, seeded by LocationsSeederData) is
            // the location the seeded "developer" user is assigned to via
            // SystemSeeder's user_locations row. ListServiceTrait's
            // location filtering (see LocationContextService) restricts
            // every list query on a model with a location_id column to the
            // acting user's accessible locations — a null location_id here
            // would make factory-created rows invisible to list/view calls
            // made as that user in "consolidated" (default) mode.
            'location_id' => 1,
            'channels' => null,
            'is_active' => true,
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }
}
