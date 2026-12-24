<?php

namespace App\Modules\Kernel\Content\Statuses;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StatusesModel>
 */
class StatusesFactory extends Factory
{
    protected $model = StatusesModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The statuses.uuid column relies on a DB-level default
            // expression (see the create_statuses_table migration), which
            // Eloquent's create() does not read back without an explicit
            // refresh(). Setting it here means factory-created models have
            // a working uuid immediately, matching the Users/LocationTypes
            // factories.
            'uuid' => (string) Str::uuid(),
            // name has a unique constraint in the migration.
            'name' => fake()->unique()->words(2, true),
            'color' => fake()->safeHexColor(),
            'description' => fake()->sentence(),
            // created_by_id is NOT NULL with no default in the migration.
            'created_by_id' => 1,
        ];
    }
}
