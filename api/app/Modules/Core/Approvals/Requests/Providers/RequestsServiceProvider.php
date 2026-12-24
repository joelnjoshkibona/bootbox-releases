<?php

namespace App\Modules\Core\Approvals\Requests\Providers;

use App\Modules\Core\Approvals\Requests\Engine\RequestsActionApprovals;
use App\Platform\Actions\ActionApprovals;
use Illuminate\Support\ServiceProvider;

/** While Approvals is on, a declared action with "approval": true waits for its request type's workflow. */
class RequestsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ActionApprovals::class, RequestsActionApprovals::class);
    }
}
