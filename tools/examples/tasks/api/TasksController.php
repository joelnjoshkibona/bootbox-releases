<?php

namespace App\Modules\Custom\Work\Tasks;

use App\Http\Controllers\Controller;
use App\Modules\Custom\Work\Tasks\Services\TasksActivityListService;
use App\Modules\Custom\Work\Tasks\Services\TasksCreateService;
use App\Modules\Custom\Work\Tasks\Services\TasksDeleteCheckService;
use App\Modules\Custom\Work\Tasks\Services\TasksDeleteService;
use App\Modules\Custom\Work\Tasks\Services\TasksEditService;
use App\Modules\Custom\Work\Tasks\Services\TasksListService;
use App\Modules\Custom\Work\Tasks\Services\TasksViewService;
use App\Platform\Http\ChildScope;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Thin: each request goes to its service. */
class TasksController extends Controller
{
    use ChildScope; // the same routes under a parent's child tab, its rows only
    use HasActivityHistory; // activityHistory(): the History tab

    protected string $activityServiceClass = TasksActivityListService::class;

    private function respond(array $result): JsonResponse
    {
        return response()->json($result, $result['code'] ?? 200);
    }

    public function list(Request $request): JsonResponse
    {
        return $this->respond(app(TasksListService::class)->execute($request->all(), false, 'csv', $this->childScope($request, TasksModel::class)['query'] ?? null));
    }

    /** Batch mode: the actions the list service names in $bulkActions. */
    public function bulkAction(Request $request): JsonResponse
    {
        return $this->respond(app(TasksListService::class)->execute_bulkAction($request->all()));
    }

    public function create(Request $request): JsonResponse
    {
        return $this->respond(app(TasksCreateService::class)->execute($this->lockToParent($request->all(), $this->childScope($request, TasksModel::class))));
    }

    public function view(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(TasksViewService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, TasksModel::class)['query'] ?? null]));
    }

    public function edit(Request $request, string $uuid): JsonResponse
    {
        $scope = $this->childScope($request, TasksModel::class);

        return $this->respond(app(TasksEditService::class)->execute($this->lockToParent($request->all(), $scope), ['uuid' => $uuid, 'query' => $scope['query'] ?? null]));
    }

    /** The base Controller runs deleteCheck() first and refuses with its reasons (DeleteRespectsDeleteCheckTest). */
    public function delete(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(TasksDeleteService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, TasksModel::class)['query'] ?? null]));
    }

    public function deleteCheck(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(TasksDeleteCheckService::class)->execute(['uuid' => $uuid, 'query' => $this->childScope($request, TasksModel::class)['query'] ?? null]));
    }
}
