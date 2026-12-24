<?php

namespace App\Modules\Kernel\Messages\Notifications;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NotificationsModel>
 */
class NotificationsFactory extends Factory
{
    protected $model = NotificationsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The notifications.uuid column relies on a DB-level default
            // expression (see the create_notifications_table migration),
            // which Eloquent's create() does not read back without an
            // explicit refresh(). Setting it here means factory-created
            // models have a working uuid immediately.
            'uuid' => (string) Str::uuid(),
            'recipient_user_id' => null,
            'recipient_email' => fake()->safeEmail(),
            'notification_action_id' => null,
            'template_code' => 'direct.test',
            'channel' => 'inapp',
            'location_id' => null,
            'source_type' => null,
            'source_id' => null,
            'subject' => fake()->sentence(),
            'body_html' => '<p>'.fake()->sentence().'</p>',
            'body_text' => fake()->sentence(),
            'attachments_json' => null,
            'data' => null,
            'status_id' => StatusesModel::PENDING,
            'dispatch_status' => 'queued',
            'error_message' => null,
            'queued_at' => now(),
            'sent_at' => null,
            'read_at' => null,
            'failed_at' => null,
            'bounced_at' => null,
            'attempt_count' => 0,
            'created_by_id' => 1,
        ];
    }
}
