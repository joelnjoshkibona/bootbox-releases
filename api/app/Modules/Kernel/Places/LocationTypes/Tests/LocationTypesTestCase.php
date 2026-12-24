<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated LocationTypes test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class LocationTypesTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createLocationTypeFixture(array $overrides = []): LocationTypesModel
    {
        return LocationTypesModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'color' => 'Test Color '.uniqid(),
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
