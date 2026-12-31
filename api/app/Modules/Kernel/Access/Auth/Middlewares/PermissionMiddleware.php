<?php

namespace App\Modules\Kernel\Access\Auth\Middlewares;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PermissionMiddleware
{
    /**
     * Handle the incoming request.
     *
     * @param  string  $permission  The permission to check; "A|B" passes with either one (a page
     *                              two modules share, e.g. Tasks.list|TaskNotes.list)
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string $permission)
    {
        // Check the specific permission (any one of A|B)
        if (! collect(explode('|', $permission))->contains(fn ($p) => Gate::allows('permission', [trim($p)]))) {
            return $this->denyAccess(
                __('You do not have the required permission: :permission', ['permission' => $permission]),
                'permission_denied',
                ['permission' => $permission]
            );
        }

        return $next($request);
    }

    /**
     * Return a standardized access denied response
     *
     * @return JsonResponse
     */
    protected function denyAccess(string $message, string $errorType, array $data = [])
    {
        return response()->json([
            'message' => $message,
            'error_type' => $errorType,
            'data' => $data,
        ], 403);
    }
}
