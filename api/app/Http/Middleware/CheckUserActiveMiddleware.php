<?php

namespace App\Http\Middleware;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use Closure;
use Illuminate\Http\Request;

class CheckUserActiveMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth('sanctum')->user();
        if ($user && (int) $user->status_id !== (int) StatusesModel::ACTIVE) {
            $user->tokens()->delete();

            return response()->json([
                'message' => __('auth.account_deactivated'),
                'force_logout' => true,
            ], 401);
        }

        return $next($request);
    }
}
