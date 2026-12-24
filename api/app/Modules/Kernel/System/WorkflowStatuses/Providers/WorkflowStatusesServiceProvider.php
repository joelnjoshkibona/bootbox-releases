<?php

namespace App\Modules\Kernel\System\WorkflowStatuses\Providers;

use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use Illuminate\Support\ServiceProvider;

/** One WorkflowStatuses per request (cached once per request, busted on save). */
class WorkflowStatusesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(WorkflowStatuses::class);
    }
}
