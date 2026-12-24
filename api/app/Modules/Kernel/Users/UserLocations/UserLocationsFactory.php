<?php

namespace App\Modules\Kernel\Users\UserLocations;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserLocationsModel>
 */
class UserLocationsFactory extends Factory
{
    protected $model = UserLocationsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'uuid' => (string) Str::uuid(),
            'user_id' => UsersModel::factory(),
            'location_id' => LocationsModel::factory(),
            'role_id' => RolesModel::factory(),
            'is_primary' => false,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
            'created_by_id' => 1,
        ];
    }
}
