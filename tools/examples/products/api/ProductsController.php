<?php

namespace App\Modules\Custom\Work\Products;

use App\Http\Controllers\Controller;
use App\Modules\Custom\Work\Products\Services\ProductsActivityListService;
use App\Modules\Custom\Work\Products\Services\ProductsCreateService;
use App\Modules\Custom\Work\Products\Services\ProductsDeleteCheckService;
use App\Modules\Custom\Work\Products\Services\ProductsDeleteService;
use App\Modules\Custom\Work\Products\Services\ProductsEditService;
use App\Modules\Custom\Work\Products\Services\ProductsListService;
use App\Modules\Custom\Work\Products\Services\ProductsViewService;
use App\Platform\Http\ChildScope;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Thin: each request goes to its service. */
class ProductsController extends Controller
{
    use ChildScope; // the same routes under a parent's child tab, its rows only
    use HasActivityHistory; // activityHistory(): the History tab

    protected string $activityServiceClass = ProductsActivityListService::class;

    private function respond(array $result): JsonResponse
    {
        return response()->json($result, $result['code'] ?? 200);
    }

    public function list(Request $request): JsonResponse
    {
        return $this->respond(app(ProductsListService::class)->execute($request->all(), false, 'csv', $this->childScope($request, ProductsModel::class)['query'] ?? null));
    }

    /** Batch mode: the actions the list service names in $bulkActions. */
    public function bulkAction(Request $request): JsonResponse
    {
        return $this->respond(app(ProductsListService::class)->execute_bulkAction($request->all()));
    }

    public function create(Request $request): JsonResponse
    {
        return $this->respond(app(ProductsCreateService::class)->execute($this->lockToParent($request->all(), $this->childScope($request, ProductsModel::class))));
    }

    public function view(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(ProductsViewService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, ProductsModel::class)['query'] ?? null]));
    }

    public function edit(Request $request, string $uuid): JsonResponse
    {
        $scope = $this->childScope($request, ProductsModel::class);

        return $this->respond(app(ProductsEditService::class)->execute($this->lockToParent($request->all(), $scope), ['uuid' => $uuid, 'query' => $scope['query'] ?? null]));
    }

    /** The base Controller runs deleteCheck() first and refuses with its reasons (DeleteRespectsDeleteCheckTest). */
    public function delete(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(ProductsDeleteService::class)->execute([], ['uuid' => $uuid, 'query' => $this->childScope($request, ProductsModel::class)['query'] ?? null]));
    }

    public function deleteCheck(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(app(ProductsDeleteCheckService::class)->execute(['uuid' => $uuid, 'query' => $this->childScope($request, ProductsModel::class)['query'] ?? null]));
    }
}
