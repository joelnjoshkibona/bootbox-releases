<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

// [generator:region:hand-imports:start]
// [generator:region:hand-imports:end]

/**
 * Shared base for every generated RequestTypeSteps test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture builder
 * below — except the hand-fixtures / hand-imports regions below, which survive
 * every --force verbatim (generator-engine v3.5.21+). Everything else in this
 * file is NOT protected the way those regions are.
 */
abstract class RequestTypeStepsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createRequestTypeStepFixture(array $overrides = []): RequestTypeStepsModel
    {
        return RequestTypeStepsModel::create(array_merge([
            'request_type_id' => RequestTypesModel::factory()->create()->id,
            'step_no' => 1,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [UsersModel::factory()->create()->id],
            'approver_combinator' => RequestTypeStepsModel::COMBINATOR_OR,
            'required_approvals' => 1,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    // [generator:region:hand-fixtures:start]
    // [generator:region:hand-fixtures:end]
}
