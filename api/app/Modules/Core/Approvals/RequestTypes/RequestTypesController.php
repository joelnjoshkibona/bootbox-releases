<?php

namespace App\Modules\Core\Approvals\RequestTypes;

use App\Http\Controllers\Controller;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesActivityListService;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesDeleteCheckService;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesDeleteService;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesListService;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesWorkflowService;
// [generator:region:custom-imports:start]
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
// [generator:region:custom-imports:end]
// [generator:region:hand-imports:start]
use Illuminate\Http\Request;

// [generator:region:hand-imports:end]

class RequestTypesController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = RequestTypesActivityListService::class;

    public function listRequestTypes(Request $request)
    {
        $result = app(RequestTypesWorkflowService::class)->list($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(RequestTypesListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createRequestTypes(Request $request)
    {
        $result = app(RequestTypesWorkflowService::class)->create($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewRequestTypes($uuid)
    {
        $result = app(RequestTypesWorkflowService::class)->view((string) $uuid);

        return response()->json($result, $result['code']);
    }

    public function editRequestTypes(Request $request, $uuid)
    {
        $result = app(RequestTypesWorkflowService::class)->edit((string) $uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function deleteRequestTypes(Request $request, $uuid)
    {
        $result = app(RequestTypesDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckRequestTypes(Request $request, $uuid)
    {
        $result = app(RequestTypesDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    // [generator:region:custom-methods:end]

    // [generator:region:hand-methods:start]
    public function setActive(Request $request, string $uuid): JsonResponse
    {
        $result = app(RequestTypesWorkflowService::class)->setActive($uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function setActionActive(Request $request, string $code): JsonResponse
    {
        $result = app(RequestTypesWorkflowService::class)->setActionActive($code, $request->all());

        return response()->json($result, $result['code']);
    }

    public function actions(): JsonResponse
    {
        $result = app(RequestTypesWorkflowService::class)->actions();

        return response()->json($result, $result['code']);
    }

    public function approverOptions(): JsonResponse
    {
        $result = app(RequestTypesWorkflowService::class)->approverOptions();

        return response()->json($result, $result['code']);
    }

    public function preview(Request $request): JsonResponse
    {
        $result = app(RequestTypesWorkflowService::class)->preview($request->all());

        return response()->json($result, $result['code']);
    }
    // [generator:region:hand-methods:end]
}
