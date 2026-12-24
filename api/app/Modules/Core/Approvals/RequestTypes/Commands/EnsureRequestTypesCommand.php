<?php

namespace App\Modules\Core\Approvals\RequestTypes\Commands;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use Illuminate\Console\Command;

class EnsureRequestTypesCommand extends Command
{
    protected $signature = 'approvals:ensure-request-types';

    protected $description = 'Give every organization a workflow for each approval-gated action; safe to run again, a deleted one is not brought back';

    public function handle(): int
    {
        $this->info('Approval workflows added to '.RequestTypesCatalog::ensureEverywhere().' organization(s).');

        return 0;
    }
}
