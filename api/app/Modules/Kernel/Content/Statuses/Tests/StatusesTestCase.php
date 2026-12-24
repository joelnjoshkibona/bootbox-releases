<?php

namespace App\Modules\Kernel\Content\Statuses\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Statuses test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class StatusesTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createStatusFixture(array $overrides = []): StatusesModel
    {
        return StatusesModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'color' => 'Test Co'.uniqid(),
            'description' => 'Test Description '.uniqid(),
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
