<?php

namespace App\Modules\Core\Access\ApiKeys\Providers;

use App\Modules\Core\Access\ApiKeys\ApiKeys;
use App\Modules\Core\Access\ApiKeys\Middlewares\ApiKeyGuardMiddleware;
use App\Modules\Kernel\Organizations\Organizations\Middlewares\ResolveOrganizationMiddleware;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\ApiMiddleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** API keys: the guard on every API request, and a key's scope on the permission gate. */
class ApiKeysServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // a request made with an API key reaches only routes opened to keys, in the key's organization, within its limit
        ApiMiddleware::before(ResolveOrganizationMiddleware::class, ApiKeyGuardMiddleware::class);

        // a call made with an API key needs the key's scope as well as the user's permission
        Gate::before(function (UsersModel $user, string $ability, array $arguments) {
            $key = $ability === 'permission' ? ApiKeys::current() : null;
            if ($key !== null && (int) $key->tokenable_id === (int) $user->id && ! $key->can((string) ($arguments[0] ?? ''))) {
                return false;
            }

            return null;
        });
    }
}
