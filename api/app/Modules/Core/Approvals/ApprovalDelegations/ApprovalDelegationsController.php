<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations;

use App\Http\Controllers\Controller;
use App\Modules\Core\Approvals\ApprovalDelegations\Services\ApprovalDelegationsActivityListService;
use App\Modules\Core\Approvals\ApprovalDelegations\Services\ApprovalDelegationsDeleteCheckService;
use App\Modules\Core\Approvals\ApprovalDelegations\Services\ApprovalDelegationsDeleteService;
use App\Modules\Core\Approvals\ApprovalDelegations\Services\ApprovalDelegationsWorkflowService;
// [generator:region:custom-imports:start]
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
// [generator:region:custom-imports:end]
// [generator:region:hand-imports:start]
use Illuminate\Http\Request;

// [generator:region:hand-imports:end]

class ApprovalDelegationsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = ApprovalDelegationsActivityListService::class;

    public function listApprovalDelegations(Request $request)
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->list($request->all());

        return response()->json($result, $result['code']);
    }

    public function createApprovalDelegations(Request $request)
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->create($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewApprovalDelegations($uuid)
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->view((string) $uuid);

        return response()->json($result, $result['code']);
    }

    public function editApprovalDelegations(Request $request, $uuid)
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->edit((string) $uuid, $request->all());

        return response()->json($result, $result['code']);
    }

    public function deleteApprovalDelegations(Request $request, $uuid)
    {
        $result = app(ApprovalDelegationsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckApprovalDelegations(Request $request, $uuid)
    {
        $result = app(ApprovalDelegationsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    // [generator:region:custom-methods:end]

    // [generator:region:hand-methods:start]
    public function end(string $uuid): JsonResponse
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->end($uuid);

        return response()->json($result, $result['code']);
    }

    /** the delegate's answer. */
    public function accept(string $uuid): JsonResponse
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->answer($uuid, true);

        return response()->json($result, $result['code']);
    }

    public function decline(string $uuid): JsonResponse
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->answer($uuid, false);

        return response()->json($result, $result['code']);
    }

    /** the ones to and from me, the asked ones first. */
    public function mine(): JsonResponse
    {
        $result = app(ApprovalDelegationsWorkflowService::class)->mine();

        return response()->json($result, $result['code']);
    }
    // [generator:region:hand-methods:end]
}
