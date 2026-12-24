<?php

namespace App\Modules\Kernel\Places\Locations;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Places\Locations\Services\LocationsActivityListService;
use App\Modules\Kernel\Places\Locations\Services\LocationsCreateService;
use App\Modules\Kernel\Places\Locations\Services\LocationsDeleteCheckService;
use App\Modules\Kernel\Places\Locations\Services\LocationsDeleteService;
use App\Modules\Kernel\Places\Locations\Services\LocationsEditService;
use App\Modules\Kernel\Places\Locations\Services\LocationsListService;
use App\Modules\Kernel\Places\Locations\Services\LocationsUserLocationsService;
use App\Modules\Kernel\Places\Locations\Services\LocationsUsersService;
use App\Modules\Kernel\Places\Locations\Services\LocationsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
// [generator:region:custom-imports:start]
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// [generator:region:custom-imports:end]

class LocationsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = LocationsActivityListService::class;

    public function listLocations(Request $request)
    {
        $result = app(LocationsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(LocationsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createLocations(Request $request)
    {
        $result = app(LocationsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewLocations($uuid)
    {
        $result = app(LocationsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editLocations(Request $request, $uuid)
    {
        $result = app(LocationsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteLocations(Request $request, $uuid)
    {
        $result = app(LocationsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckLocations(Request $request, $uuid)
    {
        $result = app(LocationsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    public function listUserLocations(Request $request, string $uuid): JsonResponse
    {
        $result = app(LocationsUserLocationsService::class)->list($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function viewUserLocations(Request $request, string $uuid, string $itemUuid): JsonResponse
    {
        $result = app(LocationsUserLocationsService::class)->view($uuid, $itemUuid);

        return response()->json($result, $result['code']);
    }

    public function deleteUserLocations(Request $request, string $uuid, string $itemUuid): JsonResponse
    {
        $result = app(LocationsUserLocationsService::class)->delete($uuid, $itemUuid);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckUserLocations(Request $request, string $uuid, string $itemUuid): JsonResponse
    {
        $result = app(LocationsUserLocationsService::class)->deleteCheck($uuid, $itemUuid);

        return response()->json($result, $result['code']);
    }

    public function locationUsers(Request $request, string $uuid): JsonResponse
    {
        $result = app(LocationsUsersService::class)->list($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function assignLocations(Request $request, string $uuid): JsonResponse
    {
        $result = app(LocationsUsersService::class)->assign($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function previewLocations(Request $request, string $uuid): JsonResponse
    {
        $result = app(LocationsUsersService::class)->previewForLocation($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function updateAssignment(Request $request, string $uuid): JsonResponse
    {
        $result = app(LocationsUsersService::class)->update($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function removeAssignment(Request $request, string $uuid): JsonResponse
    {
        $result = app(LocationsUsersService::class)->remove($uuid);

        return response()->json($result, $result['code']);
    }

    public function previewAssignment(Request $request, string $uuid): JsonResponse
    {
        $result = app(LocationsUsersService::class)->previewForAssignment($uuid, $request->all());

        return response()->json($result, $result['code']);
    }
    // [generator:region:custom-methods:end]
}
