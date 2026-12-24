<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The menu, the page and the server agree on who may open a screen: every seeded menu link of a module that is on is
 * gated by a permission some API route of the platform also checks. A link gated by a name no route checks shows to
 * users the server then refuses, or hides from users it would serve.
 */
class MenuPermissionsTest extends TestCase
{
    public function test_every_menu_link_is_gated_by_a_permission_the_api_checks(): void
    {
        $guards = collect(Route::getRoutes()->getRoutes())->flatMap(fn ($route) => $route->gatherMiddleware())->unique();
        $links = MenusModel::query()->whereNotNull('url')->where('url', '!=', '')->whereNotNull('permission')->get();
        $this->assertNotEmpty($links);

        $unchecked = $links
            ->filter(fn (MenusModel $m) => ModuleRegistry::isEnabled(Str::before($m->permission, '.')))
            ->reject(fn (MenusModel $m) => $guards->contains("permission:{$m->permission}"))
            ->map(fn (MenusModel $m) => "{$m->url} ({$m->permission})")->values()->all();

        $this->assertSame([], $unchecked, 'menu links gated by a permission no API route checks');
    }

    public function test_a_module_without_a_page_has_no_menu_link(): void
    {
        $urls = MenusModel::query()->whereNotNull('url')->pluck('url')->all();

        $this->assertNotContains('countries', $urls);
        $this->assertNotContains('phone-releases', $urls);
    }
}
