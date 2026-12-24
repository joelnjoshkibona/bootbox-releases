<?php

namespace App\Modules\Core\Approvals\RequestItems;

use App\Http\Controllers\Controller;
use App\Modules\Core\Approvals\RequestItems\Services\RequestItemsActivityListService;
use App\Modules\Core\Approvals\RequestItems\Services\RequestItemsCreateService;
use App\Modules\Core\Approvals\RequestItems\Services\RequestItemsDeleteCheckService;
use App\Modules\Core\Approvals\RequestItems\Services\RequestItemsDeleteService;
use App\Modules\Core\Approvals\RequestItems\Services\RequestItemsEditService;
use App\Modules\Core\Approvals\RequestItems\Services\RequestItemsListService;
use App\Modules\Core\Approvals\RequestItems\Services\RequestItemsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]
// [generator:region:hand-imports:start]
// [generator:region:hand-imports:end]

class RequestItemsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = RequestItemsActivityListService::class;

    public function listRequestItems(Request $request)
    {
        $result = app(RequestItemsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(RequestItemsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createRequestItems(Request $request)
    {
        $result = app(RequestItemsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewRequestItems($uuid)
    {
        $result = app(RequestItemsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editRequestItems(Request $request, $uuid)
    {
        $result = app(RequestItemsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteRequestItems(Request $request, $uuid)
    {
        $result = app(RequestItemsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckRequestItems(Request $request, $uuid)
    {
        $result = app(RequestItemsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]

    // [generator:region:hand-methods:start]
    // [generator:region:hand-methods:end]
}
