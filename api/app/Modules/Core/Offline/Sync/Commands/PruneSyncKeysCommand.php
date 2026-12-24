<?php

namespace App\Modules\Core\Offline\Sync\Commands;

use App\Modules\Core\Offline\Sync\SyncKeysModel;
use Illuminate\Console\Command;

class PruneSyncKeysCommand extends Command
{
    protected $signature = 'sync:prune-keys';

    protected $description = 'Forget the keys of changes phones sent more than 30 days ago';

    public function handle(): int
    {
        $this->info(SyncKeysModel::query()->where('created_at', '<', now()->subDays(30))->delete().' key(s) forgotten.');

        return self::SUCCESS;
    }
}
