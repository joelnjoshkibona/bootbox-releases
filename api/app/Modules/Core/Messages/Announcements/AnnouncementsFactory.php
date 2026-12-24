<?php

namespace App\Modules\Core\Messages\Announcements;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AnnouncementsModel>
 */
class AnnouncementsFactory extends Factory
{
    protected $model = AnnouncementsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The announcements.uuid column relies on a DB-level default
            // expression (see the create_announcements_table migration), which
            // Eloquent's create() does not read back without an explicit
            // refresh(). Setting it here means factory-created models have
            // a working uuid immediately.
            'uuid' => (string) Str::uuid(),
            'title' => fake()->sentence(3),
            'subject' => fake()->sentence(5),
            'body_html' => '<p>'.fake()->paragraph().'</p>',
            'body_text' => fake()->paragraph(),
            'recipients' => [
                ['type' => 'user', 'id' => UsersModel::DEVELOPER],
            ],
            'channels' => ['email'],
            'status' => 'draft',
            'created_by_id' => UsersModel::DEVELOPER,
        ];
    }

    /**
     * A announcement that has already been sent — used to exercise the
     * "only draft announcements can be edited/deleted" guards.
     */
    public function sent(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    /**
     * A announcement that is currently scheduled.
     */
    public function scheduled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
        ]);
    }
}
