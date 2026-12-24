<?php

namespace App\Modules\Kernel\System\Logs\Commands;

use App\Modules\Kernel\System\Logs\LogArchivesModel;
use App\Modules\Kernel\System\Logs\Services\LogArchiveService;
use Illuminate\Console\Command;

class RestoreLogsCommand extends Command
{
    protected $signature = 'logs:restore {month : The month, as 2026-08} {--log= : Only one log: requests, sign_ins, errors or app}';

    protected $description = 'Load an archived month of logs back into the database for 30 days';

    public function handle(LogArchiveService $archives): int
    {
        $month = (string) $this->argument('month');
        $log = $this->option('log');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || ($log !== null && ! in_array($log, LogArchiveService::LOGS, true))) {
            $this->error('Give a month as 2026-08, and --log as one of: '.implode(', ', LogArchiveService::LOGS).'.');

            return self::FAILURE;
        }
        if (! LogArchivesModel::query()->where('month', $month)->when($log, fn ($q) => $q->where('log', $log))->exists()) {
            $this->error("Nothing is archived for {$month}.");

            return self::FAILURE;
        }

        $rows = $archives->restore($month, $log);
        $this->info("Loaded {$rows} log entries of {$month}. They leave the database again after ".LogArchiveService::RESTORED_DAYS.' days; the files stay.');

        return self::SUCCESS;
    }
}
