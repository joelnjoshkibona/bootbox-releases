<?php

namespace Tests\Conventions;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Tests\TestCase;

/**
 * A platform route answers only a signed-in user, except the few that must answer before sign-in: signing in itself,
 * accepting an invitation, the phone app's updates, its error reports, and the settings the sign-in page shows. A route
 * left open by mistake lets anyone reach it, so a new public one is added here on purpose. A product's own modules
 * (Custom/) are not held to this list.
 */
class PlatformRoutesNeedSignInTest extends TestCase
{
    private const PUBLIC = '#^api/(auth/|invitations/|mobile/|app-errors$|app/version$|settings/public$)#';

    public function test_every_platform_route_answers_only_a_signed_in_user_unless_it_must_answer_before_sign_in(): void
    {
        $open = collect(app(Router::class)->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/')
                && preg_match('#^App\\\\Modules\\\\(Kernel|Core)\\\\#', $r->getActionName())
                && ! collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || str_contains($m, 'Authenticate')))
                && ! preg_match(self::PUBLIC, $r->uri()))
            ->map(fn (Route $r) => implode('|', $r->methods()).' '.$r->uri())
            ->values()->all();

        $this->assertSame([], $open, 'platform routes that answer without a sign-in');
    }
}
