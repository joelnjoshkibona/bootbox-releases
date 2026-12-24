<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\ImportRuns;
use App\Platform\Services\ModuleImports;
use App\Platform\Support\Export\CsvFile;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

/**
 * An import as a run (type `import`): the checked file (kept under its token) is imported later by GenerateReportJob
 * as the user who asked, inside their organization, then deleted. The run keeps the counts (imported, updated,
 * skipped, wrong) and the rows that did not go in, each with why; those rows are also its file ("… - not
 * imported.csv": the file's own columns and a Why column), to fix and import again.
 */
class ImportRunService implements ImportRuns
{
    public const TYPE = 'import';

    public function start(string $module, string $token, array $plan, ?string $permission): array
    {
        $userId = (int) Auth::id();
        $run = ReportsModel::create([
            'type' => self::TYPE,
            'params' => [
                'module' => $module,
                'token' => $token,
                'plan' => $plan,
                'exists' => $plan['exists'] ?? 'skip',
                'wrong' => $plan['wrong'] ?? 'nothing',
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

    public function outcome(string $uuid): ?array
    {
        return app(ReportViewRunService::class)->outcome($uuid);
    }

    /**
     * Imports the kept file as the job's user (already signed in and in their organization), then deletes it.
     *
     * @return array<string, mixed> the run's result; `file_path` set when rows did not go in
     */
    public function work(ReportsModel $run): array
    {
        $p = $run->params ?? [];
        try {
            $user = Auth::user();
            $permission = $p['permission'] ?? null;
            if (is_string($permission) && $permission !== '' && ! ($user instanceof UsersModel && app(EffectivePermissionService::class)->allows($user, $permission))) {
                throw new \RuntimeException('You can no longer import here.');
            }
            $r = app(ModuleImports::class)->import((string) ($p['module'] ?? ''), (string) ($p['token'] ?? ''), (array) ($p['plan'] ?? []), isset($p['organization_id']) ? (int) $p['organization_id'] : null);
        } finally {
            $this->forget($run);
        }
        $lang = Languages::pick($p['lang'] ?? null);
        $result = [
            'file' => (string) $r['file'],
            'rows' => $r['new'] + $r['updated'] + $r['skipped'] + $r['wrong'],
            'done' => $r['new'], 'updated' => $r['updated'], 'skipped_existing' => $r['skipped'], 'wrong' => $r['wrong'],
            'nothing' => (bool) ($r['nothing'] ?? false),
            // the batch layout's list: every row that did not go in, with why
            'skipped' => array_map(fn ($x) => ['uuid' => 'row-'.$x['row'], 'label' => __('reports.importRow', ['n' => $x['row']], $lang), 'reason' => $x['why'], 'kind' => $x['kind']], $r['rows']),
            'skipped_count' => (int) $r['rows_count'],
        ];
        if ($r['all_rows'] !== []) {
            $result['rows_file'] = $this->rowsFile($run, $r, $lang);
        }

        return $result;
    }

    /** Deletes the kept file (done, failed or canceled). */
    public function forget(ReportsModel $run): void
    {
        $token = (string) ($run->params['token'] ?? '');
        if ($token !== '' && app()->bound(ModuleImports::class)) {
            app(ModuleImports::class)->forget($token);
        }
    }

    /** The rows that did not go in, in the file's own columns and a Why column, stored as the run's file. */
    private function rowsFile(ReportsModel $run, array $r, string $lang): array
    {
        $why = __('imports.why', [], $lang);
        $path = (string) tempnam(sys_get_temp_dir(), 'imp');
        $out = fopen($path, 'w');
        fwrite($out, "\xEF\xBB\xBF".CsvFile::line([...$r['headers'], $why]));
        foreach ($r['all_rows'] as $x) {
            fwrite($out, "\n".CsvFile::line([...array_map(fn ($h) => $x['cells'][$h] ?? '', $r['headers']), $x['why']]));
        }
        fclose($out);
        $name = preg_replace('/\.(csv|txt|xlsx|xls)$/i', '', (string) $r['file']).' - '.__('imports.notImported', [], $lang).'.csv';
        $size = (int) filesize($path);
        try {
            $stored = app(ReportFilesService::class)->store($run, $path, $name);
        } finally {
            @unlink($path);
        }

        return ['path' => $stored, 'name' => $name, 'size' => $size];
    }
}
