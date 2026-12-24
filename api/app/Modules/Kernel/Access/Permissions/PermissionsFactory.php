<?php

namespace App\Modules\Kernel\Access\Permissions;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PermissionsModel>
 */
class PermissionsFactory extends Factory
{
    protected $model = PermissionsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => null,
            // The permissions.uuid column relies on a DB-level default
            // expression (see the create_permissions_table migration),
            // which Eloquent's create() does not read back without an
            // explicit refresh(). Setting it here means factory-created
            // models have a working uuid immediately.
            'uuid' => (string) Str::uuid(),
            // permissions.name is unique and the seeders pre-populate the
            // table with "{Module}.{action}" style names for every module,
            // so a plain fake()->word() risks colliding. fake()->unique()
            // avoids collisions within a run.
            'name' => fake()->unique()->word().'.'.fake()->unique()->word(),
            'title' => fake()->words(3, true),
            'module' => fake()->word(),
            'description' => fake()->paragraph(),
            // permissions.created_by_id is NOT NULL with no DB default; the
            // original factory omitted it, which fails under MySQL's strict
            // mode as soon as a test calls PermissionsModel::factory()->create().
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }
}
