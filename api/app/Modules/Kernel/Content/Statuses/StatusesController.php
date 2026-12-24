<?php

namespace App\Modules\Kernel\Content\Statuses;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Content\Statuses\Services\StatusesActivityListService;
use App\Modules\Kernel\Content\Statuses\Services\StatusesCreateService;
use App\Modules\Kernel\Content\Statuses\Services\StatusesDeleteCheckService;
use App\Modules\Kernel\Content\Statuses\Services\StatusesDeleteService;
use App\Modules\Kernel\Content\Statuses\Services\StatusesEditService;
use App\Modules\Kernel\Content\Statuses\Services\StatusesListService;
use App\Modules\Kernel\Content\Statuses\Services\StatusesViewService;
// [generator:region:custom-imports:start]
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:end]

class StatusesController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = StatusesActivityListService::class;

    public function listStatuses(Request $request)
    {
        $result = app(StatusesListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function createStatuses(Request $request)
    {
        $result = app(StatusesCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewStatuses($uuid)
    {
        $result = app(StatusesViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editStatuses(Request $request, $uuid)
    {
        $result = app(StatusesEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteStatuses(Request $request, $uuid)
    {
        $result = app(StatusesDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckStatuses(Request $request, $uuid)
    {
        $result = app(StatusesDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]
}
