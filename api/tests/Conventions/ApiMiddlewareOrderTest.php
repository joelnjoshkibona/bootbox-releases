<?php

namespace Tests\Conventions;

use App\Http\Middleware\CheckUserActiveMiddleware;
use App\Modules\Core\Access\ApiKeys\Middlewares\ApiKeyGuardMiddleware;
use App\Modules\Core\Access\ViewAs\ViewAsMiddleware;
use App\Modules\Kernel\Access\Auth\Middlewares\SlideTokenExpiryMiddleware;
use App\Modules\Kernel\Organizations\Organizations\Middlewares\ResolveOrganizationMiddleware;
use Illuminate\Routing\Router;
use Tests\TestCase;

/**
 * A feature puts its middleware in the api group from its own provider, at the place it needs among the platform's:
 * the API key guard before the organization is resolved (a key works in its own), View as last.
 */
class ApiMiddlewareOrderTest extends TestCase
{
    public function test_the_api_group_runs_in_order(): void
    {
        $this->needsModule('ApiKeys');
        $this->needsModule('ViewAs');
        $group = app(Router::class)->getMiddlewareGroups()['api'];
        $at = fn (string $m) => array_search($m, $group, true);

        $order = [CheckUserActiveMiddleware::class, ApiKeyGuardMiddleware::class, ResolveOrganizationMiddleware::class, SlideTokenExpiryMiddleware::class, ViewAsMiddleware::class];
        $positions = array_map($at, $order);
        $this->assertNotContains(false, $positions, 'each is in the api group');
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
        $this->assertSame(1, count(array_keys($group, ApiKeyGuardMiddleware::class, true)), 'added once');
    }
}
