<?php

namespace App\Modules\Kernel\System\Trash\Commands;

use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\System\Trash\Services\TrashForceDeleteService;
use App\Modules\Kernel\System\Trash\Services\TrashModuleResolver;
use App\Modules\Kernel\System\Trash\Services\TrashRecordsService;
use App\Modules\Kernel\System\Trash\TrashKeptModel;
use App\Platform\Support\AppLog;
use Illuminate\Console\Command;

/** records go for good after 30 days in the trash, in every organization (scheduled daily at 02:00). */
class PurgeTrashCommand extends Command
{
    protected $signature = 'trash:purge {--days= : Days a record stays in the trash (default 30)}';

    protected $description = 'Delete for good the records that have been in the trash longer than their module keeps them (30 days unless it says)';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: TrashRecordsService::KEEP_DAYS);
        $deleted = 0;
        $kept = 0;
        $eraser = app(TrashForceDeleteService::class);

        foreach (TrashModuleResolver::getModules() as $module) {
            $class = TrashModuleResolver::resolve($module['key']);
            // a module's own days win over --days; one that keeps its records until deleted is left alone
            $own = app(TrashRecordsService::class)->keepDays($module['key']);
            if (! $class || $own === null) {
                continue;
            }
            $before = now()->subDays($own === TrashRecordsService::KEEP_DAYS ? $days : $own);
            $records = $class::withoutGlobalScope(OrganizationScope::class)->onlyTrashed()->where('deleted_at', '<', $before)
                ->when($class === TrashKeptModel::class, fn ($query) => $query->where('module', $module['key'])); // kept aside: one table for every such module
            foreach ($records->lazyById(200) as $record) {
                $eraser->refusal($record) === null && $eraser->tryErase($record, $module['key']) ? $deleted++ : $kept++;
            }
        }

        AppLog::info('Trash', 'purge', 'Records older than the trash keeps were deleted for good', ['days' => $days, 'deleted' => $deleted, 'kept' => $kept]);
        $this->info("Deleted {$deleted} record(s) for good; kept {$kept}.");

        return self::SUCCESS;
    }
}
