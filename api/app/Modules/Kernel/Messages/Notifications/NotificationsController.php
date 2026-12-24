<?php

namespace App\Modules\Kernel\Messages\Notifications;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Messages\Notifications\Services\AccessRequestCreateService;
use App\Modules\Kernel\Messages\Notifications\Services\MyNotificationsListService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationRulesListService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationRulesSwitchService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsCreateService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsDeleteCheckService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsDeleteService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsEditService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsListService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsMarkAllReadService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsMarkReadService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsStatsService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsViewService;
use App\Platform\Support\Helpers;
use Illuminate\Http\Request;

class NotificationsController extends Controller
{
    public function unreadCount(Request $request)
    {
        // This organization's in-app rows only, as the bell lists them.
        $count = app(MyNotificationsListService::class)->unread();
        $result = Helpers::success(['count' => $count], 'Unread count fetched successfully');

        return response()->json($result, $result['code']);
    }

    /** The bell: the signed-in user's latest in-app notifications and the unread count. */
    public function myNotifications(Request $request)
    {
        $result = app(MyNotificationsListService::class)->execute($request->query());

        return response()->json(Helpers::success(
            $result['data'],
            __('messages.retrieved', ['resource' => __('messages.notifications')])
        ) + ['unread' => $result['unread']]);
    }

    /** "Request access" on the No access page. */
    public function requestAccess(Request $request)
    {
        $result = app(AccessRequestCreateService::class)->execute($request->all());

        return response()->json(Helpers::success(
            ['requested' => $result['requested'], 'requested_at' => $result['requested_at']],
            __('messages.access_requested'),
            $result['already'] ? 200 : 201
        ), $result['already'] ? 200 : 201);
    }

    public function listNotifications(Request $request)
    {
        $result = app(NotificationsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function markAllReadNotifications(Request $request)
    {
        $result = app(NotificationsMarkAllReadService::class)->execute();

        return response()->json($result, $result['code']);
    }

    public function viewNotifications($uuid)
    {
        $result = app(NotificationsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function statsNotifications(Request $request)
    {
        $result = app(NotificationsStatsService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    // Create and edit are not exposed via Routes/api.php. Notifications are
    // produced exclusively by NotificationDispatchService — a manual create
    // would inject forged system messages. Editing a delivered notification
    // tampers with the immutable audit trail. These methods and their
    // Services are kept as intentionally-dead documentation-by-code.

    public function createNotifications(Request $request)
    {
        $result = app(NotificationsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function editNotifications(Request $request, $uuid)
    {
        $result = app(NotificationsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function markReadNotifications(Request $request, $uuid)
    {
        $result = app(NotificationsMarkReadService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckNotifications($uuid)
    {
        $result = app(NotificationsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteNotifications(Request $request, $uuid)
    {
        $result = app(NotificationsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function rules()
    {
        $result = app(NotificationRulesListService::class)->execute();

        return response()->json($result, $result['code']);
    }

    public function switchRule(Request $request, string $key)
    {
        $result = app(NotificationRulesSwitchService::class)->execute($request->only('on'), ['key' => $key]);

        return response()->json($result, $result['code']);
    }
}
