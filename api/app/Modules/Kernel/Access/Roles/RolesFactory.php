<?php

namespace App\Modules\Kernel\Access\Roles;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RolesModel>
 */
class RolesFactory extends Factory
{
    protected $model = RolesModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The roles.uuid column relies on a DB-level default expression
            // (see the create_roles_table migration), which Eloquent's
            // create() does not read back without an explicit refresh().
            // Setting it here means factory-created models have a working
            // uuid immediately.
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Name '.uniqid(),
            'description' => fake()->paragraph(),
            // Only 'system' and 'custom' are real role_type values; a random
            // word string here would be unrealistic test data.
            'role_type' => 'custom',
            // Active, like a role created in normal use: only Active roles grant permissions.
            'status_id' => StatusesModel::ACTIVE,
            'permissions' => [],
            // roles.created_by_id is NOT NULL with no default.
            'created_by_id' => 1,
        ];
    }
}
