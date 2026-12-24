<?php

namespace App\Modules\Core\Work\Reports;

use App\Http\Controllers\Controller;
use App\Modules\Core\Work\Reports\Services\ReportFilesService;
use App\Modules\Core\Work\Reports\Services\ReportsActivityListService;
use App\Modules\Core\Work\Reports\Services\ReportsCreateService;
use App\Modules\Core\Work\Reports\Services\ReportsDeleteCheckService;
use App\Modules\Core\Work\Reports\Services\ReportsDeleteService;
use App\Modules\Core\Work\Reports\Services\ReportsEditService;
use App\Modules\Core\Work\Reports\Services\ReportsListService;
use App\Modules\Core\Work\Reports\Services\ReportsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use App\Platform\Support\Helpers;
// [generator:region:custom-imports:start]
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// [generator:region:custom-imports:end]

class ReportsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = ReportsActivityListService::class;

    public function listReports(Request $request)
    {
        $result = app(ReportsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(ReportsListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createReports(Request $request)
    {
        $result = app(ReportsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewReports($uuid)
    {
        $result = app(ReportsViewService::class)->execute(['uuid' => $uuid], $this->ownReports());

        return response()->json($result, $result['code']);
    }

    public function editReports(Request $request, $uuid)
    {
        $result = app(ReportsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteReports(Request $request, $uuid)
    {
        $result = app(ReportsDeleteService::class)->execute($request->all(), ['uuid' => $uuid], $this->ownReports());

        return response()->json($result, $result['code']);
    }

    public function deleteCheckReports(Request $request, $uuid)
    {
        $result = app(ReportsDeleteCheckService::class)->execute(['uuid' => $uuid], $this->ownReports());

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    /**
     * A report belongs to whoever requested it: the list shows only your own (ReportsListService),
     * and view, download, delete and its check use this same scope, so another user's report is
     * "not found" rather than readable by uuid (ReportsAreVisibleOnlyToTheirRequesterTest).
     */
    private function ownReports(): Builder
    {
        return ReportsModel::query()->where('requested_by_id', Auth::id());
    }

    /**
     * GET /api/reports/{uuid}/download -- streams the generated file once
     * ready. 404 if the report doesn't exist, 425 (Too Early) if it exists
     * but hasn't completed yet, so the frontend can tell "not found" from
     * "not ready" apart.
     */
    public function downloadReports(string $uuid)
    {
        $report = $this->ownReports()->where('uuid', $uuid)->first();
        if (! $report) {
            return response()->json(Helpers::error(__('messages.not_found', ['resource' => 'Report']), 404), 404);
        }
        if ($report->status === 'expired') {
            return response()->json(Helpers::error('This file is no longer kept. Run it again.', 410), 410);
        }
        $files = app(ReportFilesService::class);
        if (! $files->hasFile($report)) {
            return response()->json(Helpers::error('This report is not ready for download yet.', 425), 425);
        }

        return $files->download($report);
    }
    // [generator:region:custom-methods:end]
}
