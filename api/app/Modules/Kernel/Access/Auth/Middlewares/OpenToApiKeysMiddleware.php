<?php

namespace App\Modules\Kernel\Access\Auth\Middlewares;

use Closure;
use Illuminate\Http\Request;

/** `->middleware('apikey')` opens a route to API keys. It only marks the route: the API keys feature, when on, reads the mark. */
class OpenToApiKeysMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }
}
