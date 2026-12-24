<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Users test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class UsersTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createUserFixture(array $overrides = []): UsersModel
    {
        return UsersModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'username' => 'Test Username '.uniqid(),
            'email' => 'test'.uniqid().'@example.com',
            'phone' => 'Test Phone '.uniqid(),
            'password' => 'Test Password '.uniqid(),
            'password_set_at' => now()->format('Y-m-d H:i:s'),
            'status_id' => StatusesModel::factory()->create()->id,
            'last_logged_in_at' => now()->format('Y-m-d H:i:s'),
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    /** users are listed and viewed per organization, so these fixtures are users of the current one. */
    protected function createOrganizationUserFixture(array $overrides = []): UsersModel
    {
        $user = $this->createUserFixture($overrides);

        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => $this->organizationId(),
            'role_id' => MainRoles::idFor('viewer'),
            'is_primary' => true,
            'roles' => [],
            'created_by_id' => UsersModel::SYSTEM,
        ]);

        return $user;
    }
}
