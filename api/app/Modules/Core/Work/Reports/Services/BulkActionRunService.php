<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Actions\ActionGate;
use App\Platform\Services\BulkRuns;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

/**
 * a bulk action over All that match, or over more than 100 rows, as a report run (type `bulk`). The rows
 * are fixed when it starts; GenerateReportJob does them as the user who asked, inside their organization, each one
 * checked again, and stores what was done and what was skipped (with why) on the run, whose page shows it.
 */
final class BulkActionRunService implements BulkRuns
{
    public const TYPE = 'bulk';

    /** Skipped rows kept on the run: enough to read, never a huge row. */
    public const SKIPPED_KEPT = 200;

    public function start(string $listService, string $action, array $ids, array $context, array $about = []): array
    {
        $userId = (int) Auth::id();
        $run = ReportsModel::create([
            'type' => self::TYPE,
            'params' => [
                'list_service' => $listService,
                'action' => $action,
                'label' => $about['label'] ?? null,
                'module' => $this->moduleOf($listService),
                'mode' => $about['mode'] ?? 'ids',
                'ids' => array_values($ids),
                'rows' => count($ids),
                'context' => $context,
                'approved' => array_values((array) ($about['approved'] ?? [])),
                'lang' => Languages::pick(App::getLocale()),
                'organization_id' => CurrentOrganization::instance()->id(),
            ],
            'status' => 'pending',
            'requested_by_id' => $userId,
            'created_by_id' => $userId,
        ]);
        GenerateReportJob::dispatch($run->id);

        return app(ReportViewRunService::class)->present($run->fresh());
    }

    public function outcome(string $uuid): ?array
    {
        return app(ReportViewRunService::class)->outcome($uuid);
    }

    /**
     * Does the run's rows (called by GenerateReportJob, already as the user and inside the organization).
     *
     * @return array{done: int, skipped: list<array{uuid: string, label: string, reason: string}>, skipped_count: int, rows: int}
     */
    public function work(ReportsModel $run): array
    {
        $p = $run->params ?? [];
        $class = (string) ($p['list_service'] ?? '');
        if ($class === '' || ! class_exists($class) || ! method_exists($class, 'execute_bulkAction')) {
            throw new \RuntimeException('This action is not available any more.');
        }
        $response = ActionGate::approved((array) ($p['approved'] ?? []), fn () => app($class)->runningInBackground()->execute_bulkAction([
            'action' => (string) ($p['action'] ?? ''),
            'mode' => 'ids',
            'ids' => $p['ids'] ?? [],
            'context' => $p['context'] ?? [],
        ]));
        if (($response['status'] ?? false) !== true) {
            throw new \RuntimeException((string) ($response['message'] ?? 'The action could not be done.'));
        }
        $d = $response['data'] ?? [];
        $skipped = $d['skipped'] ?? [];

        return [
            'done' => (int) ($d['done'] ?? 0),
            'skipped' => array_slice($skipped, 0, self::SKIPPED_KEPT),
            'skipped_count' => count($skipped),
            'rows' => (int) ($p['rows'] ?? 0),
        ];
    }

    /** The module key a list service belongs to (App\Modules\<Tier>\<Group>\<Module>\Services\…), for the page. */
    private function moduleOf(string $listService): ?string
    {
        $parts = explode('\\', $listService);
        $at = array_search('Services', $parts, true);

        return $at ? ($parts[$at - 1] ?? null) : null;
    }
}
