<?php

namespace App\Modules\Core\Messages\Announcements\Commands;

use App\Modules\Core\Messages\Announcements\Services\ProcessDueAnnouncementsService;
use Illuminate\Console\Command;

class DispatchDueAnnouncementsCommand extends Command
{
    protected $signature = 'announcements:dispatch-due';

    protected $description = 'Send every announcement whose time has come, and move recurring ones to their next run';

    public function handle(ProcessDueAnnouncementsService $service): int
    {
        $service->execute();

        return self::SUCCESS;
    }
}
