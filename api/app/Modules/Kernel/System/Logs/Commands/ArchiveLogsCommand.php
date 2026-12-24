<?php

namespace App\Modules\Kernel\System\Logs\Commands;

use App\Modules\Kernel\System\Logs\Services\LogArchiveService;
use App\Platform\Support\AppLog;
use Illuminate\Console\Command;

class ArchiveLogsCommand extends Command
{
    protected $signature = 'logs:archive';

    protected $description = 'Move requests, sign-ins, errors and technical lines older than 90 days to monthly archive files';

    public function handle(LogArchiveService $archives): int
    {
        $done = $archives->archiveDue();
        if ($done['files'] > 0) {
            AppLog::info('Logs', 'archive.done', 'Old log entries were archived', $done);
        }
        $this->info("Archived {$done['rows']} log entries in {$done['files']} file(s).");
        if ($done['failed'] > 0) {
            $this->error("{$done['failed']} month(s) could not be archived; their entries stay in the database and are tried again at the next run.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
