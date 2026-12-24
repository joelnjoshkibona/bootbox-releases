<?php

namespace App\Modules\Kernel\System\ScheduledTasks;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\System\ScheduledTasks\Services\ScheduledTaskRunsListService;
use App\Modules\Kernel\System\ScheduledTasks\Services\ScheduledTaskRunsViewService;
use App\Modules\Kernel\System\ScheduledTasks\Services\ScheduledTasksHealthService;
use App\Modules\Kernel\System\ScheduledTasks\Services\ScheduledTasksUpcomingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduledTasksController extends Controller
{
    /** GET|POST /scheduled-tasks/runs */
    public function listRuns(Request $request): JsonResponse
    {
        $result = app(ScheduledTaskRunsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** GET /scheduled-tasks/runs/{id}/view */
    public function viewRun(int $id): JsonResponse
    {
        $result = app(ScheduledTaskRunsViewService::class)->execute(['id' => $id]);

        return response()->json($result, $result['code']);
    }

    /** GET /scheduled-tasks/upcoming */
    public function upcoming(): JsonResponse
    {
        $result = app(ScheduledTasksUpcomingService::class)->execute();

        return response()->json($result, $result['code']);
    }

    /** GET /scheduled-tasks/health */
    public function health(): JsonResponse
    {
        $result = app(ScheduledTasksHealthService::class)->execute();

        return response()->json($result, $result['code']);
    }
}
