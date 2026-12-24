<?php

namespace App\Modules\Kernel\Places\LocationTypes;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesActivityListService;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesCreateService;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesDeleteCheckService;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesDeleteService;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesEditService;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesListService;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]

class LocationTypesController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = LocationTypesActivityListService::class;

    public function listLocationTypes(Request $request)
    {
        $result = app(LocationTypesListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(LocationTypesListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createLocationTypes(Request $request)
    {
        $result = app(LocationTypesCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewLocationTypes($uuid)
    {
        $result = app(LocationTypesViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editLocationTypes(Request $request, $uuid)
    {
        $result = app(LocationTypesEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteLocationTypes(Request $request, $uuid)
    {
        $result = app(LocationTypesDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckLocationTypes(Request $request, $uuid)
    {
        $result = app(LocationTypesDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]
}
