<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Messages\NotificationSubscriptions\Services\NotificationSubscriptionsActivityListService;
use App\Modules\Kernel\Messages\NotificationSubscriptions\Services\NotificationSubscriptionsCreateService;
use App\Modules\Kernel\Messages\NotificationSubscriptions\Services\NotificationSubscriptionsDeleteCheckService;
use App\Modules\Kernel\Messages\NotificationSubscriptions\Services\NotificationSubscriptionsDeleteService;
use App\Modules\Kernel\Messages\NotificationSubscriptions\Services\NotificationSubscriptionsEditService;
use App\Modules\Kernel\Messages\NotificationSubscriptions\Services\NotificationSubscriptionsListService;
use App\Modules\Kernel\Messages\NotificationSubscriptions\Services\NotificationSubscriptionsViewService;
// [generator:region:custom-imports:start]
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:end]

class NotificationSubscriptionsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = NotificationSubscriptionsActivityListService::class;

    public function listNotificationSubscriptions(Request $request)
    {
        $result = app(NotificationSubscriptionsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(NotificationSubscriptionsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createNotificationSubscriptions(Request $request)
    {
        $result = app(NotificationSubscriptionsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewNotificationSubscriptions($uuid)
    {
        $result = app(NotificationSubscriptionsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editNotificationSubscriptions(Request $request, $uuid)
    {
        $result = app(NotificationSubscriptionsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteNotificationSubscriptions(Request $request, $uuid)
    {
        $result = app(NotificationSubscriptionsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckNotificationSubscriptions(Request $request, $uuid)
    {
        $result = app(NotificationSubscriptionsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    // [generator:region:custom-methods:end]
}
