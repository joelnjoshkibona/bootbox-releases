<?php

namespace App\Modules\Kernel\Access\Auth\Middlewares;

use App\Modules\Kernel\Access\Auth\Services\Security\TwoStepOwed;
use App\Modules\Kernel\Organizations\Organizations\Middlewares\ResolveOrganizationMiddleware;
use Closure;
use Illuminate\Http\Request;

/**
 * An organization that requires two-step verification refuses its data to a user who still owes it an authenticator
 * app, so no app can skip the setup step. Signing in and out, the profile with its two-step setup, and the
 * organization picker stay open: they are how the step is done or left. A route that needs no sign-in stays open too: it
 * gives anyone the same answer, and the phone app asks for its updates and reports its errors there. An API key is
 * never stopped.
 */
class TwoStepRequiredMiddleware
{
    public const CODE = 'two_step_required';

    /** What a user who owes the app may still reach. */
    private const OPEN = ['api/auth/*', 'api/profile', 'api/profile/two-factor', 'api/profile/two-factor/*', 'api/organizations', 'api/organizations/*'];

    public function handle(Request $request, Closure $next)
    {
        $user = auth('sanctum')->user();
        if (! $user || $request->attributes->get(ResolveOrganizationMiddleware::BOUND_ORGANIZATION) !== null || $request->is(...self::OPEN) || $this->needsNoSignIn($request)) {
            return $next($request);
        }
        if (app(TwoStepOwed::class)->for($user, $user->currentAccessToken())) {
            return response()->json(['status' => false, 'code' => 403, 'reason' => self::CODE, 'message' => __('messages.two_step_required'), 'data' => null], 403);
        }

        return $next($request);
    }

    private function needsNoSignIn(Request $request): bool
    {
        $route = $request->route();

        return $route !== null && ! collect($route->gatherMiddleware())->contains(fn ($name) => ! is_string($name) || preg_match('/auth|permission|apikey/i', $name));
    }
}
