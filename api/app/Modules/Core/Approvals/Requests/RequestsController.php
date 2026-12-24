<?php

namespace App\Modules\Core\Approvals\Requests;

use App\Http\Controllers\Controller;
use App\Modules\Core\Approvals\Requests\Services\MyNotificationSettingsService;
use App\Modules\Core\Approvals\Requests\Services\RequestsActivityListService;
use App\Modules\Core\Approvals\Requests\Services\RequestsInboxService;
use App\Modules\Core\Approvals\Requests\Services\RequestsWorkflowService;
// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]
// [generator:region:hand-imports:start]
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// [generator:region:hand-imports:end]

class RequestsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = RequestsActivityListService::class;

    public function listRequests(Request $request)
    {
        $result = app(RequestsInboxService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewRequests($uuid)
    {
        $result = app(RequestsWorkflowService::class)->view((string) $uuid);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    public function viewAct(Request $request, string $uuid): JsonResponse
    {
        $result = app(RequestsWorkflowService::class)->act($uuid, $request->all());

        return response()->json($result, $result['code']);
    }
    // [generator:region:custom-methods:end]

    // [generator:region:hand-methods:start]
    public function completeStep(string $uuid): JsonResponse
    {
        $result = app(RequestsWorkflowService::class)->completeStep($uuid);

        return response()->json($result, $result['code']);
    }

    public function cancel(string $uuid): JsonResponse
    {
        $result = app(RequestsWorkflowService::class)->cancel($uuid);

        return response()->json($result, $result['code']);
    }

    public function remind(string $uuid): JsonResponse
    {
        $result = app(RequestsWorkflowService::class)->remind($uuid);

        return response()->json($result, $result['code']);
    }

    /** The records of a request about many, by page (?page=). */
    public function rows(Request $request, string $uuid): JsonResponse
    {
        $result = app(RequestsWorkflowService::class)->rows($uuid, max(1, (int) $request->integer('page', 1)));

        return response()->json($result, $result['code']);
    }

    public function notifications(string $uuid): JsonResponse
    {
        $result = app(RequestsWorkflowService::class)->notifications($uuid);

        return response()->json($result, $result['code']);
    }

    public function myNotificationSettings(): JsonResponse
    {
        $result = app(MyNotificationSettingsService::class)->show();

        return response()->json($result, $result['code']);
    }

    public function saveMyNotificationSettings(Request $request): JsonResponse
    {
        $result = app(MyNotificationSettingsService::class)->update($request->all());

        return response()->json($result, $result['code']);
    }
    // [generator:region:hand-methods:end]
}
