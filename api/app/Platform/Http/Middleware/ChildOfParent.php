<?php

namespace App\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * a child tab's route (/{parent-route}/{parent}/{child}/…). Keeps the parent's uuid and the child's link column
 * aside for ChildScope, and takes {parent} out of the route's parameters, so the child's own controller methods
 * (list, view(uuid), …) get exactly the parameters their flat routes give them.
 */
class ChildOfParent
{
    public function handle(Request $request, Closure $next, string $parent, string $via): mixed
    {
        $route = $request->route();
        $request->attributes->set('p86', ['parent' => $parent, 'via' => $via, 'uuid' => (string) $route->parameter('parent')]);
        $route->forgetParameter('parent');

        return $next($request);
    }
}
