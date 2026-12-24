<?php

namespace App\Modules\Kernel\Organizations\Organizations\Middlewares;

use App\Http\Middleware\SetLocaleMiddleware;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use Closure;
use Illuminate\Http\Request;

/**
 * picks the organization for the request. The org slug comes from the X-Organization header
 * (sent by the SPA on every call; it reads /{org} from its own URL) or an {org} route segment.
 * Unknown slug: 404. Signed-in user who is not a member: 403. With no slug, a signed-in user
 * works in their primary organization, the same way X-Location-Id falls back to the primary
 * location. Requests with neither a slug nor a user run unscoped (sign-in, health, public).
 */
class ResolveOrganizationMiddleware
{
    /** The request attribute a guard sets to the organization its token is bound to (an API key's). */
    public const BOUND_ORGANIZATION = 'bound_organization_id';

    public function handle(Request $request, Closure $next)
    {
        // The api group runs before auth:sanctum, so ask the sanctum guard directly.
        $user = auth('sanctum')->user();

        // The org picker's own endpoints work before any organization is chosen (and with a stale
        // header): they list, enter and create organizations for the signed-in user, so run unscoped.
        if ($request->is('api/organizations/*')) {
            CurrentOrganization::instance()->set(null);

            return $next($request);
        }

        // a request made with a token bound to one organization (an API key) works in it, whatever header it sends
        $bound = $request->attributes->get(self::BOUND_ORGANIZATION);
        if ($bound !== null) {
            $organization = Organizations::find((int) $bound);
            if (! $organization || ! $user || ! Organizations::isMember($user, $organization->id)) {
                return $this->deny(403, __('messages.organization_forbidden'));
            }
            CurrentOrganization::instance()->set($organization);
            SetLocaleMiddleware::organizationsLanguage($request);

            return $next($request);
        }

        $slug = $request->header('X-Organization') ?? $request->route('org');

        if ($slug) {
            $organization = Organizations::findBySlug((string) $slug);

            if (! $organization) {
                return $this->deny(404, __('messages.organization_not_found'));
            }

            if ($user && ! Organizations::isMember($user, $organization->id)) {
                return $this->deny(403, __('messages.organization_forbidden'));
            }
        } else {
            $organization = $user ? Organizations::defaultFor($user) : null;
        }

        CurrentOrganization::instance()->set($organization);
        SetLocaleMiddleware::organizationsLanguage($request); // a request that named no language speaks the organization's

        return $next($request);
    }

    private function deny(int $code, string $message)
    {
        return response()->json(['status' => false, 'code' => $code, 'message' => $message, 'data' => null], $code);
    }
}
