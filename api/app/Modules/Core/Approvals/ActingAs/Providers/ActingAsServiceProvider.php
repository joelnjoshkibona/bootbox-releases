<?php

namespace App\Modules\Core\Approvals\ActingAs\Providers;

use App\Modules\Core\Approvals\ActingAs\ActingAs;
use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use Illuminate\Support\ServiceProvider;

/** While Approvals is on, the platform's delegated rights are acting as (per request, never cached across). */
class ActingAsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ActingAs::class);
        $this->app->scoped(DelegatedRights::class, fn ($app) => $app->make(ActingAs::class));
    }
}
