<?php

namespace App\Modules\Core\Work\Imports\Providers;

use App\Modules\Core\Work\Imports\Services\ModuleImportsService;
use App\Platform\Services\ModuleImports;
use Illuminate\Support\ServiceProvider;

/** The run that keeps an import reaches the importer through ModuleImports, never this module's own classes. */
class ImportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ModuleImports::class, ModuleImportsService::class);
    }
}
