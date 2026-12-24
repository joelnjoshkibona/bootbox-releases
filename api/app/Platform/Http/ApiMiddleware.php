<?php

namespace App\Platform\Http;

use Illuminate\Routing\Router;

/**
 * A feature's provider puts its own middleware in the api group, at the place it needs among the platform's, so
 * bootstrap/app.php names no feature: ApiMiddleware::before(ResolveOrganizationMiddleware::class, ApiKeyGuardMiddleware::class).
 */
class ApiMiddleware
{
    public static function before(string $existing, string $middleware): void
    {
        self::put($existing, $middleware, 0);
    }

    public static function after(string $existing, string $middleware): void
    {
        self::put($existing, $middleware, 1);
    }

    private static function put(string $existing, string $middleware, int $offset): void
    {
        $router = app(Router::class);
        $group = $router->getMiddlewareGroups()['api'] ?? [];
        if (in_array($middleware, $group, true)) {
            return;
        }
        $at = array_search($existing, $group, true);
        if ($at === false) {
            throw new \LogicException("{$middleware} goes next to {$existing}, which is not in the api middleware");
        }
        array_splice($group, $at + $offset, 0, [$middleware]);
        $router->middlewareGroup('api', $group);
    }
}
