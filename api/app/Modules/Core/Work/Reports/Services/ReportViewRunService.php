<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Platform\Reports\Report;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Starts an export of a report's view (the viewer's Exports): a report run (`reports` row, type `view`) that
 * GenerateReportJob turns into an Excel, CSV or PDF file over every row the view matches. The user keeps working;
 * when it is ready a notification opens the run's page. Answers 202 with the run.
 *
 * params: `report` (the Report).
 */
final class ReportViewRunService extends BaseService
{
    public const TYPE = 'view';

    protected function rules(array $data, array $params): array
    {
        /** @var Report $report */
        $report = $params['report'];
        $fields = collect($report->normalizedFields());

        return [
            'format' => ['required', 'string', Rule::in(ReportViewExportService::FORMATS)],
            'view' => ['nullable', 'string', 'max:80'],
            'filters' => ['nullable', 'array', 'max:40'],
            'params' => ['nullable', 'array'],
            'params.sort' => ['nullable', 'string', 'max:64'],
            'params.order' => ['nullable', 'string', 'in:asc,desc'],
            'cols' => ['nullable', 'array'],
            'cols.*' => ['string', Rule::in($fields->pluck('key')->all())],
            'aggs' => ['nullable', 'array'],
            'aggs.*' => ['nullable', 'string', Rule::in(['', ...Report::AGGREGATES])],
            'group' => ['nullable', 'string', Rule::in(['', ...$fields->where('group', true)->pluck('key')->all()])],
            'lang' => ['nullable', 'string', Rule::in(Languages::codes())],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var Report $report */
        $report = $params['report'];
        $lang = $valid['lang'] ?? Languages::pick(App::getLocale());
        $request = [
            'report' => $report->key(),
            'report_name' => $report->name(),
            'view' => $valid['view'] ?? null,
            'format' => $valid['format'],
            'filters' => $valid['filters'] ?? [],
            'sort' => $valid['params']['sort'] ?? null,
            'order' => $valid['params']['order'] ?? null,
            'cols' => array_values($valid['cols'] ?? []),
            'aggs' => $valid['aggs'] ?? [],
            'group' => ($valid['group'] ?? '') ?: null,
            'lang' => $lang,
            'organization_id' => $this->org(),
        ];

        if ($request['format'] === 'pdf') {
            $rows = app(ReportRowsService::class)->for($report)->aggregate(['filters' => $request['filters'], 'aggs' => []])['data']['rows'] ?? 0;
            if ($rows > ReportViewExportService::PDF_ROWS_LIMIT) {
                throw new ApplicationException(__('reports.pdf_too_many', ['total' => number_format($rows), 'limit' => number_format(ReportViewExportService::PDF_ROWS_LIMIT)], $lang), ['format' => [__('Too many rows for a PDF.')]]);
            }
        }

        return $this->ok($this->start($request, (int) $this->user()), 'We will let you know when it is ready', 202);
    }

    /** Queues a run of $request for $userId (also Run again) and returns it as its page reads it. */
    public function start(array $request, int $userId): array
    {
        $run = ReportsModel::create([
            'type' => self::TYPE,
            'params' => $request,
            'status' => 'pending',
            'requested_by_id' => $userId,
            'created_by_id' => $userId,
        ]);
        GenerateReportJob::dispatch($run->id);

        return $this->present($run->fresh());
    }

    /** The tabs of My exports and reports and the statuses each holds. */
    public const TABS = [
        'running' => ['pending', 'running'],
        'ready' => ['completed'],
        'failed' => ['failed', 'canceled', 'expired'],
    ];

    /**
     * My exports and reports: the user's own runs, newest first, in one tab (running, ready, failed), with
     * each tab's count.
     *
     * @return array{data: list<array>, counts: array<string, int>, meta: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function mine(int $userId, string $tab, int $page = 1, int $perPage = 20): array
    {
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'running';
        $own = fn () => ReportsModel::query()->where('requested_by_id', $userId);
        $counts = [];
        foreach (self::TABS as $key => $statuses) {
            $counts[$key] = $own()->whereIn('status', $statuses)->count();
        }
        $perPage = max(1, min(100, $perPage));
        $list = $own()->whereIn('status', self::TABS[$tab])->orderByDesc('id')->paginate($perPage, ['*'], 'page', max(1, $page));

        return [
            'data' => collect($list->items())->map(fn (ReportsModel $r) => $this->present($r))->values()->all(),
            'counts' => $counts,
            'meta' => ['page' => $list->currentPage(), 'per_page' => $list->perPage(), 'total' => $list->total(), 'last_page' => $list->lastPage()],
        ];
    }

    /** A run as its page reads it. */
    public function present(ReportsModel $run): array
    {
        $p = $run->params ?? [];

        return [
            'uuid' => $run->uuid,
            'number' => $run->number(),
            // someone else's run, opened from Queue: read only (no Cancel, no Run again)
            'mine' => (int) $run->requested_by_id === (int) Auth::id(),
            'type' => $run->type,
            'status' => $run->status,
            'kind' => match ($run->type) {
                self::TYPE, ListExportRunService::TYPE => 'export',
                BulkActionRunService::TYPE => 'batch',
                ImportRunService::TYPE => 'import',
                default => 'report',
            },
            'title' => match ($run->type) {
                self::TYPE => trim(($p['report_name'] ?? $p['report'] ?? '').(! empty($p['view']) ? ': '.$p['view'] : '')),
                ListExportRunService::TYPE => (string) preg_replace('/\.csv$/', '', (string) ($p['file'] ?? '')),
                ImportRunService::TYPE => (string) ($p['file'] ?? ''),
                // a batch reads as its action and how many rows ("Resend the invitation: 340 rows").
                BulkActionRunService::TYPE => trim(($p['label'] ?? $p['action'] ?? '').': '.trans_choice('reports.rows', (int) ($p['rows'] ?? 0), ['n' => number_format((int) ($p['rows'] ?? 0))], ($p['lang'] ?? 'en') === 'sw' ? 'sw' : 'en')),
                default => $run->type,
            },
            'report' => $p['report'] ?? null,
            'format' => $p['format'] ?? 'csv',
            'params' => array_diff_key($p, ['ids' => true, 'list_service' => true, 'context' => true, 'csv' => true, 'permission' => true, 'upload' => true]),
            'progress' => $run->status === 'completed' ? 100 : ($run->status === 'running' ? (int) ($run->progress ?? 0) : null),
            'result' => $run->result,
            'error_message' => $run->error_message,
            'created_at' => $run->created_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'expires_at' => $run->expires_at?->toIso8601String(),
            'keep_days' => app(ReportFilesService::class)->keepDays(),
        ];
    }

    /** What came of a batch's or an import's run (BulkRuns, ImportRuns). */
    public function outcome(string $uuid): ?array
    {
        $run = ReportsModel::query()->where('uuid', $uuid)->first();
        $r = (array) $run?->result;

        return $run === null ? null : ['status' => (string) $run->status, 'done' => (int) ($r['done'] ?? 0) + (int) ($r['updated'] ?? 0),
            'not_done' => (int) ($r['skipped_count'] ?? 0), 'error' => $run->status === 'failed' ? $run->error_message : null];
    }
}
