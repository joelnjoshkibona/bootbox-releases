<?php

namespace App\Modules\Kernel\Messages\NotificationMappings;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NotificationMappingsModel>
 */
class NotificationMappingsFactory extends Factory
{
    protected $model = NotificationMappingsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'notification_action_id' => NotificationActionsModel::factory(),
            'mailable_class' => Str::limit(fake()->words(2, true), 255, ''),
            'channel' => Str::limit(fake()->words(2, true), 255, ''),
            'is_active' => false,
            'created_by_id' => 1,
        ];
    }
}
