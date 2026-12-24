<?php

namespace App\Modules\Core\Access\ViewAs;

use App\Modules\Kernel\Users\Users\UsersModel;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * while an impersonation session is open on the request's token, the request is evaluated as
 * the viewed user or role (see ViewAsContext) and every write is refused. Runs in the api group
 * after the organization is resolved. /view-as/* (start, exit, current, preview) and logout are
 * always answered as the real admin, so the session can always be left.
 */
class ViewAsMiddleware
{
    private const READ_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, Closure $next)
    {
        // Nothing carries over from an earlier request served by this process.
        ViewAsContext::instance()->clear();

        // The api group runs before auth:sanctum, so ask the sanctum guard directly.
        $user = auth('sanctum')->user();
        $token = $user?->currentAccessToken();

        if (! $user instanceof UsersModel || ! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        $session = ImpersonationSessionsModel::withoutGlobalScopes()
            ->where('token_id', $token->id)->whereNull('ended_at')->latest('id')->first();

        if (! $session) {
            return $next($request);
        }

        if ($request->is('api/view-as/*')) {
            return $next($request);
        }

        if ($request->is('api/auth/logout')) {
            $session->update(['ended_at' => now()]); // the token is revoked next; the audit row stays

            return $next($request);
        }

        if (! in_array($request->method(), self::READ_METHODS, true)) {
            return response()->json([
                'status' => false,
                'code' => 403,
                'message' => __('messages.view_as_read_only'),
                'data' => null,
            ], 403);
        }

        $context = ViewAsContext::instance();

        if ($session->mode === ImpersonationSessionsModel::MODE_USER) {
            $viewed = UsersModel::find($session->viewed_user_id);
            if (! $viewed) {
                return $next($request);
            }
            // Everything downstream (gate, scopes, "my" endpoints) now sees the viewed user.
            auth('sanctum')->setUser($viewed);
            $request->setUserResolver(fn () => $viewed);
            $context->activate($session, $viewed);
        } else {
            $context->activate($session, null, ViewAsRoles::permissionNames($session->viewed_main_role, $session->viewed_role_id, $session->location_id));
        }

        return $next($request);
    }
}
