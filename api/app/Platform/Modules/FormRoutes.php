<?php

namespace App\Platform\Modules;

use App\Platform\Forms\CreateCheckController;
use App\Platform\Http\Middleware\FormContextOnCreate;
use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Facades\Route;

/**
 * a module whose create form may be opened with settings declares the fields in its module.json ("form_context",
 * App\Platform\Forms\FormContext). Its own create route (POST …/create on its controller) then checks a save's context
 * (FormContextOnCreate), and GET …/create/check sits beside it, guarded by the same permission. Nothing is written in
 * the module's routes file.
 */
class FormRoutes
{
    public static function register(): void
    {
        $routes = Route::getRoutes()->getRoutes();
        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (empty($module['manifest']['form_context'])) {
                continue;
            }
            $create = self::createRoute($routes, $module['namespace']."\\{$key}Controller");
            if ($create === null) {
                continue;
            }
            $create->middleware(FormContextOnCreate::class.":{$key}");
            $permission = collect($create->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'));
            Route::middleware(array_values(array_filter(['api', 'auth:sanctum', $permission])))
                ->get($create->uri().'/check', CreateCheckController::class)
                ->defaults('module', $key);
        }
    }

    /** @param  list<RouteItem>  $routes */
    private static function createRoute(array $routes, string $controller): ?RouteItem
    {
        foreach ($routes as $route) {
            if (in_array('POST', $route->methods(), true) && str_ends_with($route->uri(), '/create') && ! str_contains($route->uri(), '{')
                && str_starts_with(ltrim((string) $route->getActionName(), '\\'), $controller.'@')) {
                return $route;
            }
        }

        return null;
    }
}
