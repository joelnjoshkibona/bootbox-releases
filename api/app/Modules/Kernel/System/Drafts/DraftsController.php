<?php

namespace App\Modules\Kernel\System\Drafts;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DraftsController extends Controller
{
    public function save(Request $request): JsonResponse
    {
        $result = app(DraftsService::class)->save($request->all());

        return response()->json($result, $result['code']);
    }

    public function listMine(): JsonResponse
    {
        $result = app(DraftsService::class)->listMine();

        return response()->json($result, $result['code']);
    }

    public function listForContext(Request $request): JsonResponse
    {
        $result = app(DraftsService::class)->listForContext($request->query());

        return response()->json($result, $result['code']);
    }

    public function find(Request $request): JsonResponse
    {
        $result = app(DraftsService::class)->find($request->query());

        return response()->json($result, $result['code']);
    }

    public function discard(string $uuid): JsonResponse
    {
        $result = app(DraftsService::class)->discard($uuid);

        return response()->json($result, $result['code']);
    }
}
