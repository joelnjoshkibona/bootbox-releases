<?php

namespace App\Modules\Kernel\Access\Permissions\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Permissions test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class PermissionsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createPermissionFixture(array $overrides = []): PermissionsModel
    {
        return PermissionsModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'title' => 'Test Title '.uniqid(),
            'module' => 'Test Module '.uniqid(),
            'description' => 'Test Description '.uniqid(),
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
