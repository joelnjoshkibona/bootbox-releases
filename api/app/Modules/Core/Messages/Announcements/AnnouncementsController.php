<?php

namespace App\Modules\Core\Messages\Announcements;

use App\Http\Controllers\Controller;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsActivityListService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsCreateService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsDeleteCheckService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsDeleteService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsDownloadSkippedCsvService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsEditService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsListService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsScheduleService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsSendService;
use App\Modules\Core\Messages\Announcements\Services\AnnouncementsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\Request;

// [generator:region:custom-imports:start]
// [generator:region:custom-imports:end]

class AnnouncementsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = AnnouncementsActivityListService::class;

    public function listAnnouncements(Request $request)
    {
        $result = app(AnnouncementsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(AnnouncementsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createAnnouncements(Request $request)
    {
        $result = app(AnnouncementsCreateService::class)->execute($request->all(), $request->file('csv_file'));

        return response()->json($result, $result['code']);
    }

    public function viewAnnouncements($uuid)
    {
        $result = app(AnnouncementsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editAnnouncements(Request $request, $uuid)
    {
        $result = app(AnnouncementsEditService::class)->execute($request->all(), ['uuid' => $uuid], $request->file('csv_file'));

        return response()->json($result, $result['code']);
    }

    public function deleteAnnouncements(Request $request, $uuid)
    {
        $result = app(AnnouncementsDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckAnnouncements(Request $request, $uuid)
    {
        $result = app(AnnouncementsDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function sendAnnouncement(Request $request, $uuid)
    {
        $result = app(AnnouncementsSendService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function scheduleAnnouncement(Request $request, $uuid)
    {
        $result = app(AnnouncementsScheduleService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function downloadSkippedCsv($uuid)
    {
        $result = app(AnnouncementsDownloadSkippedCsvService::class)->execute(['uuid' => $uuid]);
        if (! $result['status']) {
            return response()->json($result, $result['code']);
        }

        // $result['data'] contains ['media' => MediaModel, 'filename' => ...]: served from its disk, wherever it is kept
        return $result['data']['media']->storage()->download(
            $result['data']['media']->file_path,
            $result['data']['filename'],
            ['Content-Type' => 'text/csv']
        );
    }

    // [generator:region:custom-methods:start]
    // [generator:region:custom-methods:end]
}
