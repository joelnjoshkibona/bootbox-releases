<?php

namespace App\Modules\Kernel\Messages\NotificationActions;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsActivityListService;
use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsCreateService;
use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsDeleteCheckService;
use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsDeleteService;
use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsEditService;
use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsListService;
use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]

class NotificationActionsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = NotificationActionsActivityListService::class;

    public function listNotificationActions(Request $request)
    {
        $result = app(NotificationActionsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(NotificationActionsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createNotificationActions(Request $request)
    {
        $result = app(NotificationActionsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewNotificationActions($uuid)
    {
        $result = app(NotificationActionsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editNotificationActions(Request $request, $uuid)
    {
        $result = app(NotificationActionsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteNotificationActions(Request $request, $uuid)
    {
        $result = app(NotificationActionsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckNotificationActions(Request $request, $uuid)
    {
        $result = app(NotificationActionsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]
}
