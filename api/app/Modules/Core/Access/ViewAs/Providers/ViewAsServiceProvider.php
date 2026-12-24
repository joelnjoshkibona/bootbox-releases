<?php

namespace App\Modules\Core\Access\ViewAs\Providers;

use App\Modules\Core\Access\ViewAs\ViewAsContext;
use App\Modules\Core\Access\ViewAs\ViewAsMiddleware;
use App\Modules\Kernel\Access\Auth\Contracts\PreviewedAccess;
use App\Modules\Kernel\Access\Auth\Middlewares\SlideTokenExpiryMiddleware;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\ApiMiddleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** View as: the request's open session (scoped, like the organization), its middleware, and a previewed role's gate. */
class ViewAsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ViewAsContext::class);
        $this->app->scoped(PreviewedAccess::class, fn ($app) => $app->make(ViewAsContext::class));
    }

    public function boot(): void
    {
        // an open View as session makes this token's requests read-only, as the viewed user or role (after the token's expiry slides)
        ApiMiddleware::after(SlideTokenExpiryMiddleware::class, ViewAsMiddleware::class);

        // a role preview is a synthetic member; its permissions are not any user's
        Gate::before(function (UsersModel $user, string $ability, array $arguments) {
            $viewAs = ViewAsContext::instance();
            if ($ability === 'permission' && $viewAs->isRole() && (int) $user->id === (int) $viewAs->session()->admin_user_id) {
                return $viewAs->allows((string) ($arguments[0] ?? ''));
            }

            return null;
        });
    }
}
