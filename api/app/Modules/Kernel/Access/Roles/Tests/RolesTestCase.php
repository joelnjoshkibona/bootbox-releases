<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Roles test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class RolesTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createRoleFixture(array $overrides = []): RolesModel
    {
        return RolesModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'description' => 'Test Description '.uniqid(),
            'role_type' => 'Test RoleType '.uniqid(),
            'status_id' => StatusesModel::factory()->create()->id,
            'permissions' => ['Countries.list'],
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
