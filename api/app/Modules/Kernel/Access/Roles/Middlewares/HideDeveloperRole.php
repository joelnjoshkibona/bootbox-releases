<?php

namespace App\Modules\Kernel\Access\Roles\Middlewares;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Developer role is the platform account's own: no organization sees, edits, copies or deletes it. Every
 * /roles/{uuid}/… route answers 404 for it, as for a role that does not exist, unless the platform account asks.
 */
class HideDeveloperRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $uuid = $request->route('uuid');
        if ($uuid !== null && (string) auth('sanctum')->id() !== (string) UsersModel::DEVELOPER) {
            $developer = RolesModel::withoutGlobalScopes()->whereKey(RolesModel::DEVELOPER)->value('uuid');
            abort_if($developer !== null && (string) $uuid === (string) $developer, 404);
        }

        return $next($request);
    }
}
