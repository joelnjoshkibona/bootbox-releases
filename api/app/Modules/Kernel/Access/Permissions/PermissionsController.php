<?php

namespace App\Modules\Kernel\Access\Permissions;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsActivityListService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsCreateService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsDeleteCheckService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsDeleteService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsEditService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsListService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsRolesService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsUserLocationsService;
use App\Modules\Kernel\Access\Permissions\Services\PermissionsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller for Permissions module API endpoints.
 *
 * Handles HTTP requests for permission CRUD operations and delegates
 * business logic to corresponding service classes.
 */
class PermissionsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = PermissionsActivityListService::class;

    /**
     * List all permissions with filtering and sorting.
     *
     * GET /api/permissions/list
     */
    public function listPermissions(Request $request): JsonResponse
    {
        $result = app(PermissionsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Create new permission.
     *
     * POST /api/permissions/create
     */
    public function createPermissions(Request $request): JsonResponse
    {
        $result = app(PermissionsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Edit existing permission by UUID.
     *
     * PUT /api/permissions/{uuid}/edit
     */
    public function editPermissions(Request $request, $uuid): JsonResponse
    {
        $result = app(PermissionsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * View single permission by UUID.
     *
     * GET /api/permissions/{uuid}/view
     */
    public function viewPermissions(string $uuid): JsonResponse
    {
        $result = app(PermissionsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * Check if permission can be deleted (returns relationships).
     *
     * GET /api/permissions/{uuid}/delete/check
     */
    public function deleteCheckPermissions(string $uuid): JsonResponse
    {
        $result = app(PermissionsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * Delete permission by UUID.
     *
     * DELETE /api/permissions/{uuid}/delete
     */
    public function deletePermissions(Request $request, string $uuid): JsonResponse
    {
        $result = app(PermissionsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * Delegation: roles that have this permission.
     *
     * GET /api/permissions/{uuid}/roles
     */
    public function roles(Request $request, string $uuid): JsonResponse
    {
        $result = app(PermissionsRolesService::class)->list($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Delegation: user-locations that effectively have this permission
     * (via role or explicit grant, minus explicit deny).
     *
     * GET /api/permissions/{uuid}/user-locations
     */
    public function userLocations(Request $request, string $uuid): JsonResponse
    {
        $result = app(PermissionsUserLocationsService::class)->list($uuid, $request->all());

        return response()->json($result, $result['code']);
    }
}
