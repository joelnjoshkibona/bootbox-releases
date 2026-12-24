<?php

namespace App\Modules\Kernel\Access\Roles;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Access\Roles\Services\RolesActivityListService;
use App\Modules\Kernel\Access\Roles\Services\RolesCatalogService;
use App\Modules\Kernel\Access\Roles\Services\RolesCreateService;
use App\Modules\Kernel\Access\Roles\Services\RolesDeleteCheckService;
use App\Modules\Kernel\Access\Roles\Services\RolesDeleteService;
use App\Modules\Kernel\Access\Roles\Services\RolesDuplicateService;
use App\Modules\Kernel\Access\Roles\Services\RolesEditService;
// [generator:region:custom-imports:start]
use App\Modules\Kernel\Access\Roles\Services\RolesHoldersService;
use App\Modules\Kernel\Access\Roles\Services\RolesListService;
use App\Modules\Kernel\Access\Roles\Services\RolesMainService;
use App\Modules\Kernel\Access\Roles\Services\RolesManagePermissionsService;
use App\Modules\Kernel\Access\Roles\Services\RolesPermissionsListService;
use App\Modules\Kernel\Access\Roles\Services\RolesUpdatePermissionsService;
use App\Modules\Kernel\Access\Roles\Services\RolesUserLocationsService;
use App\Modules\Kernel\Access\Roles\Services\RolesViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:end]

class RolesController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = RolesActivityListService::class;

    public function listRoles(Request $request)
    {
        $result = app(RolesListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(RolesListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createRoles(Request $request)
    {
        $result = app(RolesCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewRoles($uuid)
    {
        $result = app(RolesViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editRoles(Request $request, $uuid)
    {
        $result = app(RolesEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteRoles(Request $request, $uuid)
    {
        $result = app(RolesDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckRoles(Request $request, $uuid)
    {
        $result = app(RolesDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    /**
     * Manage role permissions.
     *
     * POST /api/roles/{uuid}/manage-permissions
     */
    public function managePermissions(Request $request, $uuid)
    {
        $result = app(RolesManagePermissionsService::class)->execute(array_merge($request->all(), ['uuid' => $uuid]));

        return response()->json($result, $result['code']);
    }

    /**
     * List role permissions.
     *
     * GET /api/roles/{uuid}/permissions-list
     */
    public function permissionsList(Request $request, $uuid)
    {
        $result = app(RolesPermissionsListService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * Delegation: user-locations that carry this role.
     *
     * GET /api/roles/{uuid}/user-locations
     */
    public function userLocations(Request $request, $uuid)
    {
        $result = app(RolesUserLocationsService::class)->list($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    /** GET /api/roles/main: the main roles a member can hold (the platform's and the product's). */
    public function mainRoles()
    {
        $result = app(RolesMainService::class)->execute();

        return response()->json($result, $result['code']);
    }

    /** GET /api/roles/catalog: permissions and the menu tree for the Permissions and Menus tabs. */
    public function catalog()
    {
        $result = app(RolesCatalogService::class)->execute();

        return response()->json($result, $result['code']);
    }

    /** GET /api/roles/{uuid}/holders */
    public function holders(Request $request, $uuid)
    {
        $result = app(RolesHoldersService::class)->execute(['uuid' => $uuid] + $request->only(['filters', 'params']));

        return response()->json($result, $result['code']);
    }

    /** PUT /api/roles/{uuid}/permissions: the full set, one audited write. */
    public function updatePermissions(Request $request, $uuid)
    {
        $result = app(RolesUpdatePermissionsService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /** POST /api/roles/{uuid}/duplicate */
    public function duplicate($uuid)
    {
        $result = app(RolesDuplicateService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }
    // [generator:region:custom-methods:end]
}
