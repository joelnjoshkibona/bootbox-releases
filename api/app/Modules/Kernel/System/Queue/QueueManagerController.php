<?php

namespace App\Modules\Kernel\System\Queue;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\System\Queue\Services\QueueJobDispatchService;
use App\Modules\Kernel\System\Queue\Services\QueueJobRetryService;
use App\Modules\Kernel\System\Queue\Services\QueueJobRunsListService;
use App\Modules\Kernel\System\Queue\Services\QueueJobRunsStatsService;
use App\Modules\Kernel\System\Queue\Services\QueueJobRunsViewService;
use App\Modules\Kernel\System\Queue\Services\QueueJobTypesListService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QueueManagerController extends Controller
{
    // ── Job Types ──

    /** GET /queue-manager/types */
    public function listTypes(Request $request): JsonResponse
    {
        $result = app(QueueJobTypesListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    // ── Job Runs ──

    /** GET|POST /queue-manager/runs */
    public function listRuns(Request $request): JsonResponse
    {
        $result = app(QueueJobRunsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** GET /queue-manager/runs/{uuid}/view */
    public function viewRun(string $uuid): JsonResponse
    {
        $result = app(QueueJobRunsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /** GET /queue-manager/stats */
    public function stats(Request $request): JsonResponse
    {
        $result = app(QueueJobRunsStatsService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** POST /queue-manager/dispatch */
    public function dispatch(Request $request): JsonResponse
    {
        $result = app(QueueJobDispatchService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** POST /queue-manager/runs/{uuid}/retry */
    public function retry(string $uuid): JsonResponse
    {
        $result = app(QueueJobRetryService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }
}
