<?php

namespace App\Modules\Core\Work\Reports\Providers;

use App\Modules\Core\Work\Reports\Services\BulkActionRunService;
use App\Modules\Core\Work\Reports\Services\ImportRunService;
use App\Modules\Core\Work\Reports\Services\ListExportRunService;
use App\Platform\Services\BulkRuns;
use App\Platform\Services\ImportRuns;
use App\Platform\Support\Export\ListExportRuns;
use Illuminate\Support\ServiceProvider;

/** big batches, list exports and imports run as report runs (types `bulk`, `list` and `import`), with their page and notification. */
class ReportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BulkRuns::class, BulkActionRunService::class);
        $this->app->bind(ListExportRuns::class, ListExportRunService::class);
        $this->app->bind(ImportRuns::class, ImportRunService::class);
    }
}
