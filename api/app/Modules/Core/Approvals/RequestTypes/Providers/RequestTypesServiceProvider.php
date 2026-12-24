<?php

namespace App\Modules\Core\Approvals\RequestTypes\Providers;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use App\Modules\Kernel\Organizations\Organizations\Events\OrganizationCreated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** A new organization starts with a workflow for each approval-gated action (RequestTypesCatalog). */
class RequestTypesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(OrganizationCreated::class, fn () => RequestTypesCatalog::ensure());
    }
}
