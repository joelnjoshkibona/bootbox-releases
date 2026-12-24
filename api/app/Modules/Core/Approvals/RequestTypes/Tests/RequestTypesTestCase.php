<?php

namespace App\Modules\Core\Approvals\RequestTypes\Tests;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

// [generator:region:hand-imports:start]
// [generator:region:hand-imports:end]

/**
 * Shared base for every generated RequestTypes test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture builder
 * below — except the hand-fixtures / hand-imports regions below, which survive
 * every --force verbatim (generator-engine v3.5.21+). Everything else in this
 * file is NOT protected the way those regions are.
 */
abstract class RequestTypesTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createRequestTypeFixture(array $overrides = []): RequestTypesModel
    {
        return RequestTypesModel::create(array_merge([
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'description' => 'Test Description '.uniqid(),
            'requires_approval' => true,
            'status_id' => StatusesModel::factory()->create()->id,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    // [generator:region:hand-fixtures:start]
    // [generator:region:hand-fixtures:end]
}
