<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

use App\Modules\Kernel\Places\Countries\CountriesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Countries test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class CountriesTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createCountryFixture(array $overrides = []): CountriesModel
    {
        return CountriesModel::create(array_merge([
            'iso' => 'Test Iso '.uniqid(),
            'name' => 'Test Name '.uniqid(),
            'nicename' => 'Test Nicename '.uniqid(),
            'iso3' => 'Test Iso3 '.uniqid(),
            'numcode' => 'Test Numcode '.uniqid(),
            'phonecode' => 'Test Phonecode '.uniqid(),
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
