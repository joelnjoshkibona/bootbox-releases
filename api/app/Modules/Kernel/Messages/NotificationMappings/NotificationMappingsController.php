<?php

namespace App\Modules\Kernel\Messages\NotificationMappings;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Messages\NotificationMappings\Services\NotificationMappingsActivityListService;
use App\Modules\Kernel\Messages\NotificationMappings\Services\NotificationMappingsCreateService;
use App\Modules\Kernel\Messages\NotificationMappings\Services\NotificationMappingsDeleteCheckService;
use App\Modules\Kernel\Messages\NotificationMappings\Services\NotificationMappingsDeleteService;
use App\Modules\Kernel\Messages\NotificationMappings\Services\NotificationMappingsEditService;
use App\Modules\Kernel\Messages\NotificationMappings\Services\NotificationMappingsListService;
use App\Modules\Kernel\Messages\NotificationMappings\Services\NotificationMappingsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]

class NotificationMappingsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = NotificationMappingsActivityListService::class;

    public function listNotificationMappings(Request $request)
    {
        $result = app(NotificationMappingsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(NotificationMappingsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createNotificationMappings(Request $request)
    {
        $result = app(NotificationMappingsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewNotificationMappings($uuid)
    {
        $result = app(NotificationMappingsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editNotificationMappings(Request $request, $uuid)
    {
        $result = app(NotificationMappingsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteNotificationMappings(Request $request, $uuid)
    {
        $result = app(NotificationMappingsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckNotificationMappings(Request $request, $uuid)
    {
        $result = app(NotificationMappingsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]
}
