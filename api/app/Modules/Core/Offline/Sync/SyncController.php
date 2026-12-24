<?php

namespace App\Modules\Core\Offline\Sync;

use App\Http\Controllers\Controller;
use App\Modules\Core\Offline\Sync\Services\SyncChangesService;
use App\Modules\Core\Offline\Sync\Services\SyncPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function changes(Request $request): JsonResponse
    {
        return response()->json(app(SyncChangesService::class)->execute($request->query()));
    }

    public function push(Request $request): JsonResponse
    {
        return response()->json(app(SyncPushService::class)->execute($request->all()));
    }
}
