<?php

namespace App\Modules\Core\Access\ApiKeys\Middlewares;

use App\Modules\Core\Access\ApiKeys\ApiKeys;
use App\Modules\Core\Access\ApiKeys\ApiKeysModel;
use App\Modules\Core\Access\ApiKeys\ApiKeyUsesModel;
use App\Modules\Kernel\Organizations\Organizations\Middlewares\ResolveOrganizationMiddleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * On every API request made with a key (in the api group, before the organization is resolved): the route must
 * be opened to keys (`apikey`), else 403; the key's own limit of requests a minute, else 429; the request works in the
 * key's organization (ResolveOrganizationMiddleware reads it from here); and the call is recorded after the answer,
 * with the status its caller received. The scopes are checked by the permission gate.
 */
class ApiKeyGuardMiddleware
{
    public const ATTRIBUTE = 'api_key';

    public function handle(Request $request, Closure $next): Response
    {
        $token = ApiKeys::current();
        if ($token === null) {
            return $next($request);
        }
        $key = ApiKeysModel::withoutGlobalScopes()->where('token_id', $token->id)->first();
        if ($key === null) {
            return $this->deny(401, __('This API key is not known.'));
        }
        $route = $request->route();
        if (! $route || ! in_array(ApiKeys::MIDDLEWARE, $route->gatherMiddleware(), true)) {
            return $this->record($key, $request, $this->deny(403, __('This route is not open to API keys.')));
        }
        $limiter = 'apikey:'.$key->id;
        $limit = max(1, (int) $key->rate_limit);
        if (RateLimiter::tooManyAttempts($limiter, $limit)) {
            $response = $this->deny(429, __('Too many requests with this API key: wait a minute.'));
            $response->headers->set('Retry-After', (string) RateLimiter::availableIn($limiter));

            return $this->record($key, $request, $response);
        }
        RateLimiter::hit($limiter, 60);
        $request->attributes->set(self::ATTRIBUTE, $key);
        $request->attributes->set(ResolveOrganizationMiddleware::BOUND_ORGANIZATION, (int) $key->organization_id);

        return $this->record($key, $request, $next($request));
    }

    private function record(ApiKeysModel $key, Request $request, Response $response): Response
    {
        try {
            ApiKeyUsesModel::create([
                'api_key_id' => $key->id,
                'organization_id' => $key->organization_id,
                'method' => $request->method(),
                'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
                'status' => $response->getStatusCode(),
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // the record never stands in the way of the answer
        }

        return $response;
    }

    private function deny(int $code, string $message): Response
    {
        return response()->json(['status' => false, 'code' => $code, 'message' => $message, 'data' => null], $code);
    }
}
