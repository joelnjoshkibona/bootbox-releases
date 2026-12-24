<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nothing the API says is kept by a client's HTTP cache. The phone app's web view prefers its cache to the network, so a
 * 503 answered while the server was being updated was kept and shown for that address long after the server was back
 * (a list would not load). Errors, which skip the middleware, get the same header from the exception
 * handler (bootstrap/app.php). Downloads (a file or a CSV) are left as they are.
 */
class NoStoreApiMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        return self::mark($next($request));
    }

    public static function mark(Response $response): Response
    {
        if (! $response->headers->has('Content-Disposition')) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }
}
