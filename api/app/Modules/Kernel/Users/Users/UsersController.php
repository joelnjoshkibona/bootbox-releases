<?php

namespace App\Modules\Kernel\Users\Users;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Users\UserLocations\Services\UserRemovalService;
use App\Modules\Kernel\Users\Users\Services\UsersActivityListService;
use App\Modules\Kernel\Users\Users\Services\UsersActivityLogsService;
use App\Modules\Kernel\Users\Users\Services\UsersCreateService;
use App\Modules\Kernel\Users\Users\Services\UsersDeleteCheckService;
use App\Modules\Kernel\Users\Users\Services\UsersDeleteService;
use App\Modules\Kernel\Users\Users\Services\UsersDirectGrantsService;
use App\Modules\Kernel\Users\Users\Services\UsersEditService;
use App\Modules\Kernel\Users\Users\Services\UsersForceResetPasswordService;
use App\Modules\Kernel\Users\Users\Services\UsersInviteService;
use App\Modules\Kernel\Users\Users\Services\UsersListService;
// [generator:region:custom-imports:start]
use App\Modules\Kernel\Users\Users\Services\UsersLocationAccessDataService;
use App\Modules\Kernel\Users\Users\Services\UsersLocationAssignmentService;
use App\Modules\Kernel\Users\Users\Services\UsersLocationPermissionsDataService;
use App\Modules\Kernel\Users\Users\Services\UsersLocationRolesDataService;
use App\Modules\Kernel\Users\Users\Services\UsersMainRoleService;
use App\Modules\Kernel\Users\Users\Services\UsersRequestLogsService;
use App\Modules\Kernel\Users\Users\Services\UsersResendInvitationService;
use App\Modules\Kernel\Users\Users\Services\UsersViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// [generator:region:custom-imports:end]

class UsersController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = UsersActivityListService::class;

    public function listUsers(Request $request)
    {
        $result = app(UsersListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** POST /api/users/invite */
    public function invite(Request $request)
    {
        $result = app(UsersInviteService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** PUT /api/users/{uuid}/main-role */
    public function changeMainRole(Request $request, $uuid)
    {
        $result = app(UsersMainRoleService::class)->execute($request->all(), $uuid);

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(UsersListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Export Users records to CSV, XLSX, or PDF.
     * GET /api/users/list/export?format=csv
     */
    public function exportUsers(Request $request): mixed
    {
        $data = $request->all();
        $data['params']['paginate'] = false;

        return app(UsersListService::class)->execute($data, export: true, format: $request->get('format', 'csv'));
    }

    public function createUsers(Request $request)
    {
        $result = app(UsersCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewUsers($uuid)
    {
        $result = app(UsersViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editUsers(Request $request, $uuid)
    {
        $result = app(UsersEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteUsers(Request $request, $uuid)
    {
        $result = app(UsersDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckUsers(Request $request, $uuid)
    {
        $result = app(UsersDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    /**
     * List activity logs scoped to a specific user.
     *
     * GET /api/users/{uuid}/activity-logs
     */
    public function activityLogs(Request $request, string $uuid)
    {
        $result = app(UsersActivityLogsService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * List request logs scoped to a specific user.
     *
     * GET /api/users/{uuid}/request-logs
     */
    public function requestLogs(Request $request, string $uuid)
    {
        $result = app(UsersRequestLogsService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * List all locations assigned to a user with roles/permissions data.
     *
     * GET /api/users/{uuid}/locations
     */
    public function userLocations(string $uuid)
    {
        $result = app(UsersLocationAssignmentService::class)->execute([
            'operation' => 'list',
            'user_uuid' => $uuid,
        ]);

        return response()->json($result, $result['code']);
    }

    /**
     * Delegation endpoint: user's locations + all available roles (unpaginated).
     *
     * GET /api/users/{uuid}/location-roles-data
     */
    public function locationRolesData(string $uuid)
    {
        $result = app(UsersLocationRolesDataService::class)->execute(['user_uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * Delegation endpoint: user's locations + all available permissions (unpaginated).
     *
     * GET /api/users/{uuid}/location-permissions-data
     */
    public function locationPermissionsData(string $uuid)
    {
        $result = app(UsersLocationPermissionsDataService::class)->execute(['user_uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * Unified delegation: locations + all roles + all permissions (unpaginated).
     *
     * GET /api/users/{uuid}/location-access-data
     */
    public function locationAccessData(string $uuid)
    {
        $result = app(UsersLocationAccessDataService::class)->execute(['user_uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /** POST /users/{uuid}/remove-from-organization: 409 with data.approval while it waits for approval. */
    public function removeFromOrganization(string $uuid): JsonResponse
    {
        $user = UsersModel::applyRecordScope(UsersModel::query())->where('uuid', $uuid)->firstOrFail();
        $result = app(UserRemovalService::class)->removeUser($user);

        return response()->json($result, $result['code']);
    }

    /**
     * Manage user location assignments (assign/unassign/set_primary).
     *
     * POST /api/users/{uuid}/manage-locations
     */
    public function manageLocations(Request $request, string $uuid)
    {
        $result = app(UsersLocationAssignmentService::class)->execute(
            array_merge($request->all(), ['user_uuid' => $uuid])
        );

        return response()->json($result, $result['code']);
    }

    public function viewForceResetPassword(Request $request, string $uuid): JsonResponse
    {
        $result = app(UsersForceResetPasswordService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function viewResendInvitation(Request $request, string $uuid): JsonResponse
    {
        $result = app(UsersResendInvitationService::class)->execute($request->all(), $uuid);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:end]

    /** give only this user a permission (granted_permissions on their primary row in the organization). */
    public function grantDirect(Request $request, string $uuid)
    {
        return response()->json(Helpers::success(
            app(UsersDirectGrantsService::class)->grant($uuid, $request->all()),
            __('messages.permissions_updated')
        ));
    }

    public function revokeDirect(string $uuid, string $permission)
    {
        return response()->json(Helpers::success(
            app(UsersDirectGrantsService::class)->revoke($uuid, $permission),
            __('messages.permissions_updated')
        ));
    }
}
