<?php

namespace App\Modules\Custom\Work\Quotes;

use App\Http\Controllers\Controller;
use App\Modules\Custom\Work\Quotes\Services\QuotesActivityListService;
use App\Modules\Custom\Work\Quotes\Services\QuotesCreateService;
use App\Modules\Custom\Work\Quotes\Services\QuotesDeleteCheckService;
use App\Modules\Custom\Work\Quotes\Services\QuotesDeleteService;
use App\Modules\Custom\Work\Quotes\Services\QuotesEditService;
use App\Modules\Custom\Work\Quotes\Services\QuotesListService;
use App\Modules\Custom\Work\Quotes\Services\QuotesViewService;
use App\Platform\Http\ChildScope;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Thin: each request goes to its service. */
class QuotesController extends Controller
{
    use ChildScope; // the same routes under a parent's child tab, its rows only
    use HasActivityHistory; // activityHistory(): the History tab

    protected string $activityServiceClass = QuotesActivityListService::class;

    private function respond(array $result): JsonResponse
    {
        return response()->json($result, $result['code'] ?? 200);
    }

    public function list(Request $request): JsonResponse
    {
        return $this->respond(app(QuotesListService::class)->execute($request->all(), false, 'csv', $this->childScope($request, QuotesModel::class)['query'] ?? null));
    }

    /** Batch mode: the actions the list service names in $bulkActions. */
    public function bulkAction(Request $request): JsonResponse
    {
        return $this->respond(app(QuotesListService::class)->execute_bulkAction($request->all()));
    }

    public function create(Request $request): JsonResponse
    {
        return $this->respond(app(QuotesCreateService::class)->execute($this->lockToParent($request->all(), $this->childScope($request, QuotesModel::class))));
    }

    public function view(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(QuotesViewService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, QuotesModel::class)['query'] ?? null]));
    }

    public function edit(Request $request, string $uuid): JsonResponse
    {
        $scope = $this->childScope($request, QuotesModel::class);

        return $this->respond(app(QuotesEditService::class)->execute($this->lockToParent($request->all(), $scope), ['uuid' => $uuid, 'query' => $scope['query'] ?? null]));
    }

    /** The base Controller runs deleteCheck() first and refuses with its reasons (DeleteRespectsDeleteCheckTest). */
    public function delete(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(QuotesDeleteService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, QuotesModel::class)['query'] ?? null]));
    }

    public function deleteCheck(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(QuotesDeleteCheckService::class)->execute(['uuid' => $uuid, 'query' => $this->childScope($request, QuotesModel::class)['query'] ?? null]));
    }
}
