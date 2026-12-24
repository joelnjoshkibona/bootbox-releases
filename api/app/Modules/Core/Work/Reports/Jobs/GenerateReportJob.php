<?php

namespace App\Modules\Core\Work\Reports\Jobs;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Core\Work\Reports\Services\BulkActionRunService;
use App\Modules\Core\Work\Reports\Services\ImportRunService;
use App\Modules\Core\Work\Reports\Services\ListExportRunService;
use App\Modules\Core\Work\Reports\Services\ReportFilesService;
use App\Modules\Core\Work\Reports\Services\ReportViewExportService;
use App\Modules\Core\Work\Reports\Services\ReportViewRunService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\LoginHistoryModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\Queue\BaseQueueJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Reports\ReportDefinitions;
use App\Platform\Support\AppLog;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * A run: "queue a job -> notify on completion -> download a result". Three kinds: `view` (a report's view
 * as Excel, CSV or PDF), `access` (aggregates LoginHistoryModel -- country/IP breakdown) and `user_activity`
 * (pulls ActivityLogsModel + RequestLogsModel for one user). Each writes a file kept privately for its requester
 * (ReportFilesService: never a Media row, deleted after report_files_keep_days), records its progress while it
 * writes, and dispatches a notification -- QueueHistoryListener still handles the generic
 * PENDING/RUNNING/COMPLETED/FAILED bookkeeping on queue_job_runs the same as
 * every other job; this class only owns the ReportsModel row itself and the
 * user-facing notification, which QueueHistoryListener has no business
 * knowing about.
 */
class GenerateReportJob extends BaseQueueJob
{
    protected string $queueJobTypeKey = 'report.generate';

    public function __construct(private readonly int $reportId) {}

    public function execute(): void
    {
        $report = ReportsModel::findOrFail($this->reportId);
        // a run canceled before it starts never starts; the guarded update also loses to a cancel made meanwhile.
        if (! ReportsModel::query()->whereKey($report->id)->whereIn('status', ['pending', 'running'])->update(['status' => 'running', 'progress' => 0])) {
            return;
        }
        $report->refresh();
        $started = microtime(true);

        if (in_array($report->type, [ReportViewRunService::TYPE, ListExportRunService::TYPE], true)) {
            try {
                $this->exportView($report);
            } catch (RunCanceled) {
                AppLog::info('Reports', 'run.canceled', 'A running export stopped when it was canceled', ['run' => $report->id]);

                return;
            }
            AppLog::info('Reports', 'run.done', 'A run made its file', ['run' => $report->id, 'rows' => $report->fresh()->result['rows'] ?? 0, 'ms' => (int) ((microtime(true) - $started) * 1000)]);

            return;
        }
        if (in_array($report->type, [BulkActionRunService::TYPE, ImportRunService::TYPE], true)) {
            $this->runBulk($report);

            return;
        }

        $rows = match ($report->type) {
            'access' => $this->buildAccessReport($report->params ?? []),
            'user_activity' => $this->buildUserActivityReport($report->params ?? []),
            default => throw new \RuntimeException("Unknown report type: {$report->type}"),
        };

        $path = $this->writeCsv($report->type, $rows);

        try {
            $files = app(ReportFilesService::class);
            $name = $report->type.'-'.now()->format('Y-m-d').'.csv';
            $report->update([
                'status' => 'completed', 'progress' => 100, 'finished_at' => now(),
                'file_path' => $files->store($report, $path, $name),
                'result' => ['file' => $name, 'format' => 'csv', 'rows' => count($rows['rows']), 'size' => (int) filesize($path)],
                'expires_at' => now()->addDays($files->keepDays()),
            ]);
            AppLog::info('Reports', 'run.done', 'A run made its file', ['run' => $report->id, 'rows' => count($rows['rows']), 'ms' => (int) ((microtime(true) - $started) * 1000)]);

            app(NotificationDispatchService::class)->dispatch($report->requested_by_id, 'report.completed', [
                'report_type' => $report->type,
                'report_uuid' => $report->uuid,
                'app_name' => config('app.name'),
            ]);
        } finally {
            @unlink($path);
        }
    }

    public function failed(\Throwable $e): void
    {
        $report = ReportsModel::find($this->reportId);
        if (! $report || $report->status === 'canceled') {
            return;
        }

        $report->update(['status' => 'failed', 'error_message' => $e->getMessage(), 'finished_at' => now()]);
        if ($report->type === ImportRunService::TYPE) {
            app(ImportRunService::class)->forget($report);
        }
        AppLog::error('Reports', 'run.failed', 'A run failed', ['run' => $report->id, ...AppLog::reason($e)]);

        try {
            app(NotificationDispatchService::class)->dispatch($report->requested_by_id, 'report.failed', [
                'report_type' => $this->typeLabel($report),
                'report_uuid' => $report->uuid,
                'error_message' => $e->getMessage(),
                'app_name' => config('app.name'),
                ...$this->actionUrl($report),
            ]);
        } catch (\Throwable $notifyError) {
            Log::warning('Failed to send report.failed notification: '.$notifyError->getMessage());
        }
    }

    /**
     * Exports: a report's view as Excel, CSV or PDF over every matching row, or a module list's export as CSV (type
     * `list`), made as the user who asked for it, inside their organization, with what they may still open (a lost
     * permission fails the run).
     */
    private function exportView(ReportsModel $run): void
    {
        $p = $run->params ?? [];
        $user = UsersModel::find($run->requested_by_id);
        if (! $user) {
            throw new \RuntimeException('The user who asked for this export no longer exists.');
        }
        $previous = Auth::user();
        Auth::setUser($user);
        $locale = App::getLocale();
        App::setLocale(Languages::pick($p['lang'] ?? null));
        try {
            $work = function () use ($run, $p) {
                $files = app(ReportFilesService::class);
                if ($run->type === ListExportRunService::TYPE) { // a list's export: its own rows and columns
                    $file = app(ListExportRunService::class)->write($p, $this->progress($run));
                } else {
                    $report = ReportDefinitions::find((string) ($p['report'] ?? ''));
                    if (! $report) {
                        throw new \RuntimeException('This report is not available to you any more.');
                    }
                    $file = app(ReportViewExportService::class)->write($report, $p, $this->progress($run));
                }
                try {
                    $stored = $files->store($run, $file['path'], $file['name']);
                } finally {
                    @unlink($file['path']);
                }

                return [$stored, ['file' => $file['name'], 'format' => $p['format'], 'rows' => $file['rows'], 'size' => $file['size'], 'preview' => $file['preview']], $files->keepDays()];
            };
            [$stored, $result, $keepDays] = ! empty($p['organization_id'])
                ? CurrentOrganization::instance()->run((int) $p['organization_id'], $work)
                : $work();
        } finally {
            App::setLocale($locale);
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
        }

        // canceled while the file was being stored: the file goes and the run stays canceled.
        if (! ReportsModel::query()->whereKey($run->id)->where('status', 'running')->update(['status' => 'completed', 'progress' => 100, 'file_path' => $stored, 'result' => $result, 'finished_at' => now(), 'expires_at' => now()->addDays($keepDays)])) {
            app(ReportFilesService::class)->expire($run->fill(['file_path' => $stored]));

            throw new RunCanceled;
        }
        $run->refresh();

        app(NotificationDispatchService::class)->dispatch($run->requested_by_id, 'report.completed', [
            'report_type' => $this->typeLabel($run),
            'report_uuid' => $run->uuid,
            'app_name' => config('app.name'),
            ...$this->actionUrl($run),
        ]);
    }

    /**
     * Records how far the file is (the progress on the run's page): a whole percent, written when it moves on, held
     * below 100 until the file is stored. At most about once a second it also reads whether the user canceled the
     * run, and stops it (RunCanceled) if so.
     */
    private function progress(ReportsModel $run): callable
    {
        $last = 0;
        $at = 0.0;

        return function (int $done, int $total) use ($run, &$last, &$at) {
            if (microtime(true) - $at < 1.0) {
                return;
            }
            $at = microtime(true);
            $pct = $total > 0 ? min(99, (int) floor($done * 100 / $total)) : 0;
            $moved = ReportsModel::query()->whereKey($run->id)->where('status', 'running')->update($pct > $last ? ['progress' => $pct] : ['updated_at' => now()]);
            if (! $moved) {
                throw new RunCanceled;
            }
            $last = max($last, $pct);
        };
    }

    /**
     * a bulk action's rows (All that match, or more than 100), or an import's file, done as the user who started it,
     * inside their organization; what was done and what was skipped (with why) is kept on the run.
     */
    private function runBulk(ReportsModel $run): void
    {
        $result = $this->asRequester($run, fn () => $run->type === ImportRunService::TYPE
            ? app(ImportRunService::class)->work($run)
            : app(BulkActionRunService::class)->work($run));

        $update = ['status' => 'completed', 'progress' => 100, 'finished_at' => now()];
        if (isset($result['rows_file'])) { // an import's rows that did not go in, as a file to fix and import again
            $update += ['file_path' => $result['rows_file']['path'], 'expires_at' => now()->addDays(app(ReportFilesService::class)->keepDays())];
            $result['rows_file'] = ['name' => $result['rows_file']['name'], 'size' => $result['rows_file']['size']];
        }
        if (! empty($result['nothing'])) { // "import nothing" met a wrong row: nothing went in, and the run says why
            $lang = Languages::pick($run->params['lang'] ?? null);
            $update = ['status' => 'failed', 'error_message' => trans_choice('reports.importNothing', (int) $result['wrong'], ['n' => (int) $result['wrong']], $lang)] + $update;
        }
        $run->update($update + ['result' => $result]);
        if ($run->status === 'failed') {
            app(NotificationDispatchService::class)->dispatch($run->requested_by_id, 'report.failed', [
                'report_type' => $this->typeLabel($run), 'report_uuid' => $run->uuid, 'error_message' => $run->error_message,
                'app_name' => config('app.name'), ...$this->actionUrl($run),
            ]);

            return;
        }

        app(NotificationDispatchService::class)->dispatch($run->requested_by_id, 'report.completed', [
            'report_type' => $this->typeLabel($run),
            'report_uuid' => $run->uuid,
            'app_name' => config('app.name'),
            ...$this->actionUrl($run),
        ]);
    }

    /** Runs $work as the user who asked for $run, in their language and organization. */
    private function asRequester(ReportsModel $run, \Closure $work): mixed
    {
        $p = $run->params ?? [];
        $user = UsersModel::find($run->requested_by_id);
        if (! $user) {
            throw new \RuntimeException('The user who asked for this no longer exists.');
        }
        $previous = Auth::user();
        Auth::setUser($user);
        $locale = App::getLocale();
        App::setLocale(Languages::pick($p['lang'] ?? null));
        try {
            return ! empty($p['organization_id'])
                ? CurrentOrganization::instance()->run((int) $p['organization_id'], $work)
                : $work();
        } finally {
            App::setLocale($locale);
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }

    private function typeLabel(ReportsModel $run): string
    {
        return match ($run->type) {
            ReportViewRunService::TYPE => (string) ($run->params['report_name'] ?? 'report'),
            ListExportRunService::TYPE => (string) ($run->params['file'] ?? 'export'),
            BulkActionRunService::TYPE, ImportRunService::TYPE => app(ReportViewRunService::class)->present($run)['title'],
            default => $run->type,
        };
    }

    /** A view export's or a batch's notification opens its run's page. */
    private function actionUrl(ReportsModel $run): array
    {
        return in_array($run->type, [ReportViewRunService::TYPE, BulkActionRunService::TYPE, ListExportRunService::TYPE, ImportRunService::TYPE], true) ? ['action_url' => 'reports/runs/'.$run->uuid] : [];
    }

    public function getDispatchData(): array
    {
        // page: where Queue opens this job (the run's own page)
        $uuid = ReportsModel::query()->whereKey($this->reportId)->value('uuid');

        return ['reportId' => $this->reportId] + ($uuid ? ['page' => 'reports/runs/'.$uuid] : []);
    }

    /**
     * @return array{header: string[], rows: array<int, array<int, string>>}
     */
    private function buildAccessReport(array $params): array
    {
        $query = LoginHistoryModel::query();
        if (! empty($params['date_from'])) {
            $query->where('occurred_at', '>=', $params['date_from']);
        }
        if (! empty($params['date_to'])) {
            $query->where('occurred_at', '<=', $params['date_to']);
        }

        $rows = $query->orderBy('occurred_at', 'desc')->get(['user_id', 'ip_address', 'country_code', 'user_agent', 'occurred_at']);

        return [
            'header' => ['User ID', 'IP Address', 'Country', 'User Agent', 'Occurred At'],
            'rows' => $rows->map(fn ($r) => [
                $r->user_id,
                $r->ip_address,
                $r->country_code ?? 'Unknown',
                $r->user_agent ?? '',
                optional($r->occurred_at)->toDateTimeString() ?? '',
            ])->all(),
        ];
    }

    /**
     * @return array{header: string[], rows: array<int, array<int, string>>}
     */
    private function buildUserActivityReport(array $params): array
    {
        $userId = $params['user_id'] ?? null;

        $activity = ActivityLogsModel::query()
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when(! empty($params['date_from']), fn ($q) => $q->where('created_at', '>=', $params['date_from']))
            ->when(! empty($params['date_to']), fn ($q) => $q->where('created_at', '<=', $params['date_to']))
            ->orderBy('created_at', 'desc')
            ->get(['user_id', 'module', 'action', 'message', 'created_at']);

        $requests = RequestLogsModel::query()
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when(! empty($params['date_from']), fn ($q) => $q->where('created_at', '>=', $params['date_from']))
            ->when(! empty($params['date_to']), fn ($q) => $q->where('created_at', '<=', $params['date_to']))
            ->where('response_status', '>=', 400)
            ->orderBy('created_at', 'desc')
            ->get(['user_id', 'method', 'url', 'response_status', 'created_at']);

        $rows = $activity->map(fn ($r) => [
            'activity', $r->user_id, "{$r->module}.{$r->action}", $r->message, $r->created_at->toDateTimeString(),
        ])->concat(
            $requests->map(fn ($r) => [
                'failed_request', $r->user_id, "{$r->method} {$r->url}", "HTTP {$r->response_status}", $r->created_at->toDateTimeString(),
            ])
        )->sortByDesc(fn ($row) => $row[4])->values()->all();

        return [
            'header' => ['Type', 'User ID', 'Event', 'Detail', 'Occurred At'],
            'rows' => $rows,
        ];
    }

    private function writeCsv(string $type, array $report): string
    {
        $path = sys_get_temp_dir().'/report-'.$type.'-'.uniqid().'.csv';
        $handle = fopen($path, 'w');
        fputcsv($handle, $report['header']);
        foreach ($report['rows'] as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        return $path;
    }
}
