<?php

namespace App\Modules\Core\Places\Wards;

use App\Http\Controllers\Controller;
use App\Modules\Core\Places\Wards\Services\WardsActivityListService;
use App\Modules\Core\Places\Wards\Services\WardsCreateService;
use App\Modules\Core\Places\Wards\Services\WardsDeleteCheckService;
use App\Modules\Core\Places\Wards\Services\WardsDeleteService;
use App\Modules\Core\Places\Wards\Services\WardsEditService;
use App\Modules\Core\Places\Wards\Services\WardsListService;
use App\Modules\Core\Places\Wards\Services\WardsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]

class WardsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = WardsActivityListService::class;

    public function listWards(Request $request)
    {
        $result = app(WardsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(WardsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createWards(Request $request)
    {
        $result = app(WardsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewWards($uuid)
    {
        $result = app(WardsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editWards(Request $request, $uuid)
    {
        $result = app(WardsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteWards(Request $request, $uuid)
    {
        $result = app(WardsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckWards(Request $request, $uuid)
    {
        $result = app(WardsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]
}
