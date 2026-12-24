<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

// [generator:region:hand-imports:start]
// [generator:region:hand-imports:end]

/**
 * Shared base for every generated ApprovalDelegations test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture builder
 * below — except the hand-fixtures / hand-imports regions below, which survive
 * every --force verbatim (generator-engine v3.5.21+). Everything else in this
 * file is NOT protected the way those regions are.
 */
abstract class ApprovalDelegationsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createApprovalDelegationFixture(array $overrides = []): ApprovalDelegationsModel
    {
        return ApprovalDelegationsModel::create(array_merge([
            'delegator_user_id' => UsersModel::factory()->create()->id,
            'delegate_user_id' => UsersModel::factory()->create()->id,
            'valid_from' => now()->toDateString(),
            'valid_to' => now()->toDateString(),
            'reason' => 'Test Reason '.uniqid(),
            'status' => 'Test St'.uniqid(),
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    // [generator:region:hand-fixtures:start]
    // [generator:region:hand-fixtures:end]
}
