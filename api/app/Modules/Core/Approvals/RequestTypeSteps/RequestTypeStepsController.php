<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps;

use App\Http\Controllers\Controller;
use App\Modules\Core\Approvals\RequestTypeSteps\Services\RequestTypeStepsActivityListService;
use App\Modules\Core\Approvals\RequestTypeSteps\Services\RequestTypeStepsCreateService;
use App\Modules\Core\Approvals\RequestTypeSteps\Services\RequestTypeStepsDeleteCheckService;
use App\Modules\Core\Approvals\RequestTypeSteps\Services\RequestTypeStepsDeleteService;
use App\Modules\Core\Approvals\RequestTypeSteps\Services\RequestTypeStepsEditService;
use App\Modules\Core\Approvals\RequestTypeSteps\Services\RequestTypeStepsListService;
use App\Modules\Core\Approvals\RequestTypeSteps\Services\RequestTypeStepsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]
// [generator:region:hand-imports:start]
// [generator:region:hand-imports:end]

class RequestTypeStepsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = RequestTypeStepsActivityListService::class;

    public function listRequestTypeSteps(Request $request)
    {
        $result = app(RequestTypeStepsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(RequestTypeStepsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createRequestTypeSteps(Request $request)
    {
        $result = app(RequestTypeStepsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewRequestTypeSteps($uuid)
    {
        $result = app(RequestTypeStepsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editRequestTypeSteps(Request $request, $uuid)
    {
        $result = app(RequestTypeStepsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteRequestTypeSteps(Request $request, $uuid)
    {
        $result = app(RequestTypeStepsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckRequestTypeSteps(Request $request, $uuid)
    {
        $result = app(RequestTypeStepsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]

    // [generator:region:hand-methods:start]
    // [generator:region:hand-methods:end]
}
