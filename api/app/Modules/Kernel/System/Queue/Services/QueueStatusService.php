<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\Process;

class QueueStatusService
{
    public function isQueueRunning(): bool
    {
        try {
            // Get the project name from the environment
            $projectName = config('app.name');
            $workerName = strtolower(str_replace(' ', '_', $projectName)).'_worker';

            // Check if our specific worker is running
            $result = Process::run("ps aux | grep '[a]rtisan queue:work' | grep '{$workerName}'");

            if (! $result->successful()) {
                return false;
            }

            $output = $result->output();

            // Check if our worker is in the output
            return str_contains($output, 'artisan queue:work') && str_contains($output, $workerName);
        } catch (\Exception $e) {
            throw new ApplicationException('Failed to check queue status: '.$e->getMessage());
        }
    }

    public function ensureQueueRunning(): void
    {
        if (! $this->isQueueRunning()) {
            $projectName = config('app.name');
            $workerName = strtolower(str_replace(' ', '_', $projectName)).'_worker';

            throw new ApplicationException(
                "Queue worker '{$workerName}' is not running. ".
                "Please start it using: php artisan queue:work --timeout=0 --name={$workerName}"
            );
        }
    }
}
