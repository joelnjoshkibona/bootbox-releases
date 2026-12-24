<?php

namespace App\Modules\Kernel\Messages\NotificationActions;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NotificationActionsModel>
 */
class NotificationActionsFactory extends Factory
{
    protected $model = NotificationActionsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The notification_actions.uuid column relies on a DB-level
            // default expression (see the create_notification_actions_table
            // migration), which Eloquent's create() does not read back
            // without an explicit refresh(). Setting it here means
            // factory-created models have a working uuid immediately.
            'uuid' => (string) Str::uuid(),
            'action_key' => 'Test ActionKey '.uniqid(),
            'label' => Str::limit(fake()->words(2, true), 200, ''),
            'module' => Str::limit(fake()->words(2, true), 100, ''),
            'description' => fake()->paragraph(),
            'is_active' => false,
            'is_subscribable' => false,
            'created_by_id' => 1,
        ];
    }
}
