<?php

namespace App\Modules\Custom\Work\TaskNotes;

use App\Http\Controllers\Controller;
use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesActivityListService;
use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesCreateService;
use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesDeleteCheckService;
use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesDeleteService;
use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesEditService;
use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesListService;
use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesViewService;
use App\Platform\Http\ChildScope;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Thin: each request goes to its service. */
class TaskNotesController extends Controller
{
    use ChildScope; // the same routes under a parent's child tab, its rows only
    use HasActivityHistory; // activityHistory(): the History tab

    protected string $activityServiceClass = TaskNotesActivityListService::class;

    private function respond(array $result): JsonResponse
    {
        return response()->json($result, $result['code'] ?? 200);
    }

    public function list(Request $request): JsonResponse
    {
        return $this->respond(app(TaskNotesListService::class)->execute($request->all(), false, 'csv', $this->childScope($request, TaskNotesModel::class)['query'] ?? null));
    }

    /** Batch mode: the actions the list service names in $bulkActions. */
    public function bulkAction(Request $request): JsonResponse
    {
        return $this->respond(app(TaskNotesListService::class)->execute_bulkAction($request->all()));
    }

    public function create(Request $request): JsonResponse
    {
        return $this->respond(app(TaskNotesCreateService::class)->execute($this->lockToParent($request->all(), $this->childScope($request, TaskNotesModel::class))));
    }

    public function view(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(TaskNotesViewService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, TaskNotesModel::class)['query'] ?? null]));
    }

    public function edit(Request $request, string $uuid): JsonResponse
    {
        $scope = $this->childScope($request, TaskNotesModel::class);

        return $this->respond(app(TaskNotesEditService::class)->execute($this->lockToParent($request->all(), $scope), ['uuid' => $uuid, 'query' => $scope['query'] ?? null]));
    }

    /** The base Controller runs deleteCheck() first and refuses with its reasons (DeleteRespectsDeleteCheckTest). */
    public function delete(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(TaskNotesDeleteService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, TaskNotesModel::class)['query'] ?? null]));
    }

    public function deleteCheck(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(TaskNotesDeleteCheckService::class)->execute(['uuid' => $uuid, 'query' => $this->childScope($request, TaskNotesModel::class)['query'] ?? null]));
    }
}
