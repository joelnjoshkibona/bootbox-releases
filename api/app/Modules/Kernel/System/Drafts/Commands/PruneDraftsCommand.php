<?php

namespace App\Modules\Kernel\System\Drafts\Commands;

use App\Modules\Kernel\System\Drafts\DraftsModel;
use Illuminate\Console\Command;

class PruneDraftsCommand extends Command
{
    protected $signature = 'drafts:prune';

    protected $description = 'Delete drafts past their expiry (14-day sliding window from the last save)';

    public function handle(): int
    {
        $deleted = DraftsModel::where('expires_at', '<', now())->delete();

        $this->info("Pruned {$deleted} expired draft(s).");

        return 0;
    }
}
