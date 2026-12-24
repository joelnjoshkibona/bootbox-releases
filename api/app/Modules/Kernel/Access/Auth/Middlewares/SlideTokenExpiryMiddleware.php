<?php

namespace App\Modules\Kernel\Access\Auth\Middlewares;

use App\Modules\Kernel\Access\Auth\Services\Auth\IssueSessionService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * a "keep me signed in" token (named with IssueSessionService::REMEMBER_SUFFIX) lasts 30
 * days after its last use. On an authenticated request its expires_at is pushed forward to
 * now + 30 days, at most once a day, so reads stay cheap. Other tokens keep their fixed expiry.
 */
class SlideTokenExpiryMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // The api group runs before auth:sanctum, so ask the sanctum guard directly.
        $token = auth('sanctum')->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken
            && str_ends_with((string) $token->name, IssueSessionService::REMEMBER_SUFFIX)
            && $token->exists
            && $token->expires_at !== null) {
            $target = now()->addDays(IssueSessionService::REMEMBER_DAYS);

            if ($token->expires_at->lt($target->copy()->subDay())) {
                $token->forceFill(['expires_at' => $target])->save();
            }
        }

        return $response;
    }
}
