<?php

namespace App\Modules\Core\Work\Reports\Commands;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Core\Work\Reports\Services\ReportFilesService;
use App\Platform\Support\AppLog;
use Illuminate\Console\Command;

/** deletes the files of runs past their keep date (report_files_keep_days); the runs stay, marked expired. */
class ExpireReportFilesCommand extends Command
{
    protected $signature = 'reports:expire';

    protected $description = 'Delete the files of export and report runs past their keep date';

    public function handle(ReportFilesService $files): int
    {
        $n = 0;
        ReportsModel::query()->where('status', 'completed')->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->orderBy('id')->each(function (ReportsModel $run) use ($files, &$n) {
                $files->expire($run);
                $n++;
            });

        AppLog::info('Reports', 'files.expired', 'Expired run files deleted', ['count' => $n]);
        $this->info("Expired {$n} run file(s).");

        return self::SUCCESS;
    }
}
