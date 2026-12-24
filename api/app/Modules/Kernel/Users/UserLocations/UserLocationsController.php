<?php

namespace App\Modules\Kernel\Users\UserLocations;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsActivityListService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsCreateService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsDeleteCheckService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsDeleteService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsEditService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsListService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsManagePermissionsService;
// [generator:region:custom-imports:start]
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsManageRolesService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:end]

class UserLocationsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = UserLocationsActivityListService::class;

    public function listUserLocations(Request $request)
    {
        $result = app(UserLocationsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(UserLocationsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createUserLocations(Request $request)
    {
        $result = app(UserLocationsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewUserLocations($uuid)
    {
        $result = app(UserLocationsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editUserLocations(Request $request, $uuid)
    {
        $result = app(UserLocationsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteUserLocations(Request $request, $uuid)
    {
        $result = app(UserLocationsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckUserLocations(Request $request, $uuid)
    {
        $result = app(UserLocationsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    /**
     * Manage roles for a user-location (UPDATE JSON column).
     *
     * POST /api/user-locations/{uuid}/manage-roles
     */
    public function manageRoles(Request $request, $uuid)
    {
        $result = app(UserLocationsManageRolesService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * Manage permissions for a user-location (UPDATE JSON columns).
     *
     * POST /api/user-locations/{uuid}/manage-permissions
     */
    public function managePermissions(Request $request, $uuid)
    {
        $result = app(UserLocationsManagePermissionsService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }
    // [generator:region:custom-methods:end]
}
