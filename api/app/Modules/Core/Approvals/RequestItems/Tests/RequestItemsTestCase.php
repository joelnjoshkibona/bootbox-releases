<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

use App\Modules\Core\Approvals\RequestItems\RequestItemsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

// [generator:region:hand-imports:start]
// [generator:region:hand-imports:end]

/**
 * Shared base for every generated RequestItems test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture builder
 * below — except the hand-fixtures / hand-imports regions below, which survive
 * every --force verbatim (generator-engine v3.5.21+). Everything else in this
 * file is NOT protected the way those regions are.
 */
abstract class RequestItemsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createRequestItemFixture(array $overrides = []): RequestItemsModel
    {
        return RequestItemsModel::create(array_merge([
            'request_id' => RequestsModel::factory()->create()->id,
            'item_id' => null,
            'description' => 'Test Description '.uniqid(),
            'quantity' => 1,
            'amount' => 1,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    // [generator:region:hand-fixtures:start]
    // [generator:region:hand-fixtures:end]
}
