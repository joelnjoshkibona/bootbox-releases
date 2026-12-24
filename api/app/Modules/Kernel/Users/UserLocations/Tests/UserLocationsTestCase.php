<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated UserLocations test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class UserLocationsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    // [generator:region:hand-fixtures:start]
    /**
     * A user location the delete check allows: not primary, and not the user's only one. Deleting a
     * user's primary or only location is refused (UserLocationsDeleteCheckService), and since the
     * base controller runs that check before every delete, the server enforces it too.
     */
    protected function createDeletableUserLocationFixture(): UserLocationsModel
    {
        $primary = $this->createUserLocationFixture();
        $devLocationId = UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id');

        return $this->createUserLocationFixture([
            'user_id' => $primary->user_id,
            'location_id' => LocationsModel::factory()->create(['parent_id' => $devLocationId])->id,
            'is_primary' => false,
        ]);
    }
    // [generator:region:hand-fixtures:end]

    protected function createUserLocationFixture(array $overrides = []): UserLocationsModel
    {
        return UserLocationsModel::create(array_merge([
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id') ?? LocationsModel::factory()->create()->id,
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => ['test'],
            'granted_permissions' => ['Countries.list'],
            'denied_permissions' => ['Countries.view'],
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
