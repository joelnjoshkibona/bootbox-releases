<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Export\CsvFile;
use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\ListCsv;
use App\Platform\Support\Export\ListExportRuns;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

/**
 * A module list's export as a run (type `list`): POST /<module>/list/export starts it, GenerateReportJob makes the
 * CSV later as the user who asked, inside their organization, with the same rows and columns GET sends at once.
 */
class ListExportRunService implements ListExportRuns
{
    public const TYPE = 'list';

    public function start(string $csv, ExportView $view, string $fileName, ?string $permission): array
    {
        $userId = (int) Auth::id();
        $run = ReportsModel::create([
            'type' => self::TYPE,
            'params' => [
                'csv' => $csv,
                'view' => $view->toArray(),
                'file' => $fileName,
                'format' => 'csv',
                'permission' => $permission,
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

    /** Run again: the same export, if the user may still see the list. */
    public function again(ReportsModel $run): array
    {
        $p = $run->params ?? [];
        $this->mayStill($p);

        return $this->start((string) $p['csv'], ExportView::fromArray((array) ($p['view'] ?? [])), (string) ($p['file'] ?? 'export.csv'), $p['permission'] ?? null);
    }

    /**
     * The file, as the job's user (already signed in and in their organization), checking for a cancel each page.
     *
     * @return array{path: string, name: string, rows: int, size: int, preview: array{columns: list<string>, rows: list<list<string>>}}
     */
    public function write(array $p, callable $progress): array
    {
        $this->mayStill($p);
        $class = (string) ($p['csv'] ?? '');
        if (! is_subclass_of($class, ListCsv::class)) {
            throw new \RuntimeException('This list can no longer be exported.');
        }
        /** @var ListCsv $csv */
        $csv = app($class);
        $view = ExportView::fromArray((array) ($p['view'] ?? []));
        $columns = $csv->columns($view, ExportText::current());
        $cells = array_column($columns, 1);
        $preview = ['columns' => array_map('strval', array_column($columns, 0)), 'rows' => []];
        $rows = 0;
        $path = (string) tempnam(sys_get_temp_dir(), 'list');
        $out = fopen($path, 'w');
        try {
            fwrite($out, CsvFile::line(array_column($columns, 0)));
            $csv->rows($view, function (array $page) use ($out, $cells, &$preview, &$rows, $progress) {
                foreach ($page as $row) {
                    $line = array_map(fn ($cell) => $cell($row), $cells);
                    fwrite($out, "\n".CsvFile::line($line));
                    if (count($preview['rows']) < ReportViewExportService::PREVIEW_ROWS) {
                        $preview['rows'][] = array_map(fn ($v) => (string) $v, $line);
                    }
                    $rows++;
                }
                $progress($rows, 0); // the whole count is not known ahead: the run's page shows it working, and a cancel stops it
            });
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($path);

            throw $e;
        }
        fclose($out);

        return ['path' => $path, 'name' => (string) ($p['file'] ?? 'export.csv'), 'rows' => $rows, 'size' => (int) filesize($path), 'preview' => $preview];
    }

    private function mayStill(array $p): void
    {
        $user = Auth::user();
        $permission = $p['permission'] ?? null;
        if (is_string($permission) && $permission !== '' && ! ($user instanceof UsersModel && app(EffectivePermissionService::class)->allows($user, $permission))) {
            throw new \RuntimeException('You can no longer see this list.');
        }
    }
}
