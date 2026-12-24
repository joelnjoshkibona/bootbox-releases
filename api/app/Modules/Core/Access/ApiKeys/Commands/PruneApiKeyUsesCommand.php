<?php

namespace App\Modules\Core\Access\ApiKeys\Commands;

use App\Modules\Core\Access\ApiKeys\ApiKeyUsesModel;
use Illuminate\Console\Command;

class PruneApiKeyUsesCommand extends Command
{
    protected $signature = 'api-keys:prune';

    protected $description = 'Delete the record of API keys\' calls older than 30 days';

    public function handle(): int
    {
        $deleted = ApiKeyUsesModel::query()->where('created_at', '<', now()->subDays(30))->delete();
        $this->info("Pruned {$deleted} API key call(s).");

        return self::SUCCESS;
    }
}
