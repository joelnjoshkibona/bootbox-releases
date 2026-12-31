<?php

namespace App\Modules\Core\Work\Reports;

use App\Http\Controllers\Controller;
use App\Modules\Core\Work\Reports\Services\ImportRunService;
use App\Modules\Core\Work\Reports\Services\ListExportRunService;
use App\Modules\Core\Work\Reports\Services\ReportFilesService;
use App\Modules\Core\Work\Reports\Services\ReportRowsService;
use App\Modules\Core\Work\Reports\Services\ReportViewExportService;
use App\Modules\Core\Work\Reports\Services\ReportViewRunService;
use App\Modules\Core\Work\Reports\Services\ReportViewsDeleteService;
use App\Modules\Core\Work\Reports\Services\ReportViewsSaveService;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Content\Menus\Support\MenuWords;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Reports\Report;
use App\Platform\Reports\ReportDefinitions;
use App\Platform\Support\Export\CsvFile;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\ListExport;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The report viewer's API. Reports are definitions the modules declare (ReportDefinitions); a user sees
 * only those whose permission they hold, and an unknown report and a forbidden one both answer 404.
 *
 *   GET /reports/catalog                 the reports this user may open
 *   GET /reports/view/{key}                the definition: fields, quick-tab field and sorts
 *   GET /reports/view/{key}/rows           the rows, by the list contract
 *   GET /reports/view/{key}/aggregate      totals over every row the view matches, ignoring pages
 *   GET /reports/view/{key}/counts         the quick tabs' counts
 *   GET /reports/view/{key}/export         the view as CSV, every matching row
 *   GET /reports/view/{key}/chart          the chart builder's figures over every matching row
 *   POST /reports/view/{key}/views         save a view (PUT …/views/{uuid}, DELETE …/views/{uuid}: the user's own)
 *   POST /reports/view/{key}/run           export the view as Excel, CSV or PDF, as a background run: 202
 *   GET /reports/runs                      My exports and reports: the user's own runs by tab (running, ready, failed)
 *   GET /reports/runs/{uuid}               a run's page; POST …/rerun, …/cancel; GET …/download (the user's own)
 *
 * (The report runs under /reports/{uuid} are the background exports a user asked for; they are unchanged.)
 */
class ReportViewerController extends Controller
{
    public function catalog(): JsonResponse
    {
        $rows = array_values(array_map(fn (Report $r) => [
            'key' => $r->key(),
            'name' => $r->name(),
            'description' => $r->description(),
            'module' => MenuWords::of($r->module()),
            'fields' => count($r->fieldKeys()),
        ], ReportDefinitions::visible()));
        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return response()->json(Helpers::success(['data' => $rows, 'all_rows_limit' => app(ReportRowsService::class)->allRowsLimit()]));
    }

    public function definition(string $key): JsonResponse
    {
        $report = $this->report($key);

        $views = ReportViewsModel::query()->with('user')->usableBy($report->key(), (int) Auth::id())
            ->orderByDesc('is_default')->orderBy('name')->get()
            ->map(fn (ReportViewsModel $v) => $v->toView((int) Auth::id()))->values();

        return response()->json(Helpers::success([...$report->toDefinition(), 'all_rows_limit' => app(ReportRowsService::class)->allRowsLimit(), 'pdf_rows_limit' => ReportViewExportService::PDF_ROWS_LIMIT, 'views' => $views]));
    }

    public function chart(Request $request, string $key): JsonResponse
    {
        return response()->json(Helpers::success(app(ReportRowsService::class)->for($this->report($key))->chart($request->all())));
    }

    public function createView(Request $request, string $key): JsonResponse
    {
        $result = app(ReportViewsSaveService::class)->execute($request->all(), ['report' => $this->report($key)]);

        return response()->json($result, $result['code']);
    }

    public function updateView(Request $request, string $key, string $uuid): JsonResponse
    {
        $report = $this->report($key);
        $result = app(ReportViewsSaveService::class)->execute($request->all(), ['report' => $report, 'view' => $this->ownView($report, $uuid)]);

        return response()->json($result, $result['code']);
    }

    public function deleteView(string $key, string $uuid): JsonResponse
    {
        $report = $this->report($key);
        $result = app(ReportViewsDeleteService::class)->execute([], ['view' => $this->ownView($report, $uuid)]);

        return response()->json($result, $result['code']);
    }

    public function run(Request $request, string $key): JsonResponse
    {
        $result = app(ReportViewRunService::class)->execute($request->all(), ['report' => $this->report($key)]);

        return response()->json($result, $result['code']);
    }

    public function myRuns(Request $request): JsonResponse
    {
        $data = app(ReportViewRunService::class)->mine((int) Auth::id(), (string) $request->query('tab', 'running'), (int) $request->query('page', 1), (int) $request->query('per_page', 20));

        return response()->json(Helpers::success($data));
    }

    public function showRun(string $uuid): JsonResponse
    {
        return response()->json(Helpers::success(app(ReportViewRunService::class)->present($this->visibleRun($uuid))));
    }

    /** Run again: the same request as a new run; a report the user can no longer open is not found. */
    public function rerun(string $uuid): JsonResponse
    {
        $run = $this->ownRun($uuid);
        if ($run->type === ListExportRunService::TYPE) {
            try {
                return response()->json(Helpers::success(app(ListExportRunService::class)->again($run), 'We will let you know when it is ready', 202), 202);
            } catch (\RuntimeException $e) {
                return response()->json(Helpers::error($e->getMessage(), 403), 403);
            }
        }
        abort_if($run->type !== ReportViewRunService::TYPE, 422, __('Only an export can be run again here.'));
        $this->report((string) ($run->params['report'] ?? ''));

        return response()->json(Helpers::success(app(ReportViewRunService::class)->start($run->params, (int) Auth::id()), 'We will let you know when it is ready', 202), 202);
    }

    /**
     * Cancel: a waiting run stops before it starts; a running export stops at its next row check and keeps no file. A
     * running batch can't be canceled: its action is done in one step.
     */
    public function cancelRun(string $uuid): JsonResponse
    {
        $run = $this->ownRun($uuid);
        $can = $run->status === 'pending' || ($run->status === 'running' && in_array($run->type, [ReportViewRunService::TYPE, ListExportRunService::TYPE], true));
        if (! $can || ! ReportsModel::query()->whereKey($run->id)->whereIn('status', ['pending', 'running'])->update(['status' => 'canceled', 'finished_at' => now()])) {
            return response()->json(Helpers::error('Only a run that is waiting, or an export that is running, can be canceled.', 422), 422);
        }

        if ($run->type === ImportRunService::TYPE) { // its kept file goes with it
            app(ImportRunService::class)->forget($run);
        }

        return response()->json(Helpers::success(app(ReportViewRunService::class)->present($run->fresh()), 'Run canceled'));
    }

    public function downloadRun(string $uuid)
    {
        $run = $this->visibleRun($uuid);
        if ($run->status === 'expired') {
            return response()->json(Helpers::error('This file is no longer kept. Run it again.', 410), 410);
        }
        $files = app(ReportFilesService::class);
        if (! $files->hasFile($run)) {
            return response()->json(Helpers::error('This file is not ready yet.', 425), 425);
        }

        // The file keeps the name its run page shows.
        return $files->download($run);
    }

    /** The user's own run, or anyone's for who sees the Queue (a run's page opens from there, read only). */
    private function visibleRun(string $uuid): ReportsModel
    {
        $user = Auth::user();
        if ($user instanceof UsersModel && app(EffectivePermissionService::class)->allows($user, 'QueueManager.view')) {
            $run = ReportsModel::query()->where('uuid', $uuid)->first();
            abort_if($run === null, 404, __('messages.not_found', ['resource' => 'Run']));

            return $run;
        }

        return $this->ownRun($uuid);
    }

    private function ownRun(string $uuid): ReportsModel
    {
        $run = ReportsModel::query()->where('requested_by_id', Auth::id())->where('uuid', $uuid)->first();
        abort_if($run === null, 404, __('messages.not_found', ['resource' => 'Run']));

        return $run;
    }

    /** One of the user's own views of this report; anyone else's (shared or not) answers 404. */
    private function ownView(Report $report, string $uuid): ReportViewsModel
    {
        $view = ReportViewsModel::query()->where('report_key', $report->key())->where('user_id', Auth::id())->where('uuid', $uuid)->first();
        abort_if($view === null, 404, __('messages.not_found', ['resource' => 'View']));

        return $view;
    }

    public function rows(Request $request, string $key): JsonResponse
    {
        $result = app(ReportRowsService::class)->for($this->report($key))->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function aggregate(Request $request, string $key): JsonResponse
    {
        $result = app(ReportRowsService::class)->for($this->report($key))->aggregate($request->all());

        return response()->json($result, $result['code']);
    }

    public function counts(Request $request, string $key): JsonResponse
    {
        $result = app(ReportRowsService::class)->for($this->report($key))->counts($request->all());

        return response()->json($result, $result['code']);
    }

    public function export(Request $request, string $key): StreamedResponse
    {
        $report = $this->report($key);
        $service = app(ReportRowsService::class)->for($report);
        $view = ExportView::from($request);
        $fields = $report->normalizedFields();
        $name = preg_replace('/[^\w .-]+/', '', $report->name()).' - '.now()->format('Y-m-d').'.csv';
        $organization = CurrentOrganization::instance()->get();

        return response()->stream(function () use ($service, $view, $fields, $organization) {
            $write = function () use ($service, $view, $fields) {
                echo CsvFile::line(array_column($fields, 'label'));
                ListExport::run(fn () => $service->execute($view->listData()), function (array $rows) use ($fields) {
                    $out = '';
                    foreach ($rows as $row) {
                        $out .= "\n".CsvFile::line(array_map(fn ($f) => $row[$f['key']] ?? '', $fields));
                    }
                    echo $out;
                });
            };
            $organization ? CurrentOrganization::instance()->run($organization, $write) : $write();
        }, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function report(string $key): Report
    {
        $report = ReportDefinitions::find($key);
        abort_if($report === null, 404, __('messages.not_found', ['resource' => 'Report']));

        return $report;
    }
}
