<?php

namespace Tests\Conventions;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A record's change history shows the values that changed, so reading it needs a permission, the same one that opens
 * the record: signed in is not enough, or a user could read the history of records they may not see.
 */
class ActivityNeedsPermissionTest extends TestCase
{
    public function test_every_record_history_route_checks_a_permission(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => Str::is('api/*/{uuid}/activity', $route->uri()))
            ->reject(fn ($route) => collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'permission:')))
            ->map(fn ($route) => $route->uri())->values()->all();

        $this->assertSame([], $open, 'record history routes that need only sign-in');
    }
}
