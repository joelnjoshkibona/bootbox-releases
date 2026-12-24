<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Locations test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class LocationsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createLocationFixture(array $overrides = []): LocationsModel
    {
        return LocationsModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            'parent_id' => $this->organizationId(),
            'status_id' => StatusesModel::factory()->create()->id,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
