<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

// [generator:region:hand-imports:start]
// [generator:region:hand-imports:end]

/**
 * Shared base for every generated Requests test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture builder
 * below — except the hand-fixtures / hand-imports regions below, which survive
 * every --force verbatim (generator-engine v3.5.21+). Everything else in this
 * file is NOT protected the way those regions are.
 */
abstract class RequestsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createRequestFixture(array $overrides = []): RequestsModel
    {
        return RequestsModel::create(array_merge([
            'number' => 'RQ-'.now()->year.'-'.uniqid(),
            'request_type_id' => RequestTypesModel::factory()->create()->id,
            'requester_id' => UsersModel::factory()->create()->id,
            'location_id' => null,
            'amount' => 1,
            'reason' => 'Test Reason '.uniqid(),
            'status' => RequestsModel::STATUS_DRAFT,
            'current_step' => 0,
            'subject_type' => null,
            'subject_id' => null,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    // [generator:region:hand-fixtures:start]
    /**
     * A request type with a real single-step approval chain naming $approverId (or, when
     * omitted, a freshly created user) as the sole approver.
     */
    protected function createRequestTypeWithStep(?int $approverId = null, array $typeOverrides = []): RequestTypesModel
    {
        $approverId ??= UsersModel::factory()->create()->id;
        $this->assignInOrganization($approverId);

        $type = RequestTypesModel::factory()->create(array_merge([
            'requires_approval' => true,
            'status_id' => (int) StatusesModel::ACTIVE,
        ], $typeOverrides));

        RequestTypeStepsModel::factory()->create([
            'request_type_id' => $type->id,
            'step_no' => 1,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [$approverId],
            'approver_combinator' => RequestTypeStepsModel::COMBINATOR_OR,
            'required_approvals' => 1,
        ]);

        return $type;
    }

    /**
     * Approvers are resolved only among users assigned inside the request's organization: gives $userId a
     * plain assignment at the current organization's root unless they already have one there.
     */
    protected function assignInOrganization(int $userId): void
    {
        $organizationId = $this->organizationId();
        if (UserLocationsModel::query()->where('user_id', $userId)->whereIn('location_id', Organizations::locationIdsIn($organizationId))->exists()) {
            return;
        }

        UserLocationsModel::create([
            'user_id' => $userId,
            'location_id' => $organizationId,
            'is_primary' => true,
            'role_id' => MainRoles::idFor('viewer', $organizationId),
            'roles' => [],
            'created_by_id' => (int) UsersModel::DEVELOPER,
        ]);
    }

    /**
     * Switch the acting user for the rest of the test to $user, granting them every permission
     * this module's own actions need (Requests.act included) via a real role/UserLocations row
     * -- a freshly factory-created user otherwise has none, per ActsWithoutPermission's own
     * doc-comment on how permission checks walk userLocations.
     */
    protected function actingAsApprover(UsersModel $user): void
    {
        $permissionIds = PermissionsModel::where('name', 'like', 'Requests.%')
            ->pluck('name')
            ->all();

        $role = RolesModel::factory()->create(['permissions' => $permissionIds]);

        // One assignment per organization (they may already hold the plain one that makes them an approver).
        UserLocationsModel::updateOrCreate(
            ['user_id' => $user->id, 'location_id' => $this->organizationId()],
            ['is_primary' => true, 'role_id' => $role->id, 'roles' => [], 'created_by_id' => (int) UsersModel::DEVELOPER]
        );

        Sanctum::actingAs($user->fresh());
    }
    // [generator:region:hand-fixtures:end]
}
