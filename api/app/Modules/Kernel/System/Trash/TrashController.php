<?php

namespace App\Modules\Kernel\System\Trash;

use App\Modules\Kernel\System\Trash\Services\TrashForceDeleteService;
use App\Modules\Kernel\System\Trash\Services\TrashListService;
use App\Modules\Kernel\System\Trash\Services\TrashModulesService;
use App\Modules\Kernel\System\Trash\Services\TrashRestoreService;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trash: Trash.list / Trash.restore / Trash.purge on the routes; which modules' records one sees (their
 * {Module}.list, the current organization) is TrashRecordsService's.
 */
class TrashController
{
    /** GET /api/trash/modules */
    public function listModules(): JsonResponse
    {
        return $this->json(app(TrashModulesService::class)->execute());
    }

    /** GET /api/trash/list: every module's deleted records. */
    public function listAll(Request $request): JsonResponse
    {
        return $this->json(app(TrashListService::class)->execute($request->all()));
    }

    /** GET /api/trash/{module}/list */
    public function listTrashed(Request $request, string $module): JsonResponse
    {
        return $this->json(app(TrashListService::class)->execute($request->all(), $module));
    }

    /** POST /api/trash/{module}/{uuid}/restore */
    public function restore(string $module, string $uuid): JsonResponse
    {
        return $this->json(app(TrashRestoreService::class)->execute($module, $uuid));
    }

    /** POST /api/trash/{module}/restore-bulk { uuids } */
    public function restoreBulk(Request $request, string $module): JsonResponse
    {
        $uuids = array_filter((array) $request->input('uuids', []), 'is_string');
        if (! $uuids) {
            return response()->json(Helpers::error(__('messages.no_records_selected'), 400), 400);
        }

        return $this->json(app(TrashRestoreService::class)->executeBulk($module, $uuids));
    }

    /** DELETE /api/trash/{module}/{uuid}/force-delete */
    public function forceDelete(string $module, string $uuid): JsonResponse
    {
        return $this->json(app(TrashForceDeleteService::class)->execute($module, $uuid));
    }

    /** DELETE /api/trash/empty */
    public function emptyTrash(): JsonResponse
    {
        return $this->json(app(TrashForceDeleteService::class)->emptyTrash());
    }

    private function json(array $result): JsonResponse
    {
        return response()->json($result, $result['code']);
    }
}
