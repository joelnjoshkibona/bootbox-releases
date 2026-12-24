<?php

namespace App\Modules\Core\Places\Wards\Tests;

use App\Modules\Core\Places\Wards\WardsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Wards test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class WardsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createWardFixture(array $overrides = []): WardsModel
    {
        return WardsModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'district' => 'Test District '.uniqid(),
            'district_id' => 1,
            'district_code' => 'Test DistrictCode '.uniqid(),
            'region_id' => 1,
            'region_code' => 'Test RegionCode '.uniqid(),
            'region' => 'Test Region '.uniqid(),
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
