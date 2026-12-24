<?php

namespace App\Modules\Kernel\System\Logs;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\System\Logs\Services\OrganizationActivityListService;
use App\Modules\Kernel\System\Logs\Services\OrganizationActivityViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The organization's own activity log (who did what), as opposed to LogsController's server-wide platform logs. */
class OrganizationActivityController extends Controller
{
    /** GET|POST /activity/list */
    public function list(Request $request): JsonResponse
    {
        $result = app(OrganizationActivityListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** GET /activity/{uuid}/view */
    public function view(string $uuid): JsonResponse
    {
        $result = app(OrganizationActivityViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }
}
