<?php

namespace App\Platform\Modules;

use App\Platform\Actions\ModuleActionController;
use App\Platform\Actions\ModuleActions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * an action declared in a module's module.json gets its route, POST /api/{module}/{uuid}/{action}, on the platform's
 * one action controller, guarded by its permission ({Module}.{action}). The module writes no route or controller code.
 */
class ActionRoutes
{
    public static function register(): void
    {
        foreach (ModuleRegistry::enabled() as $module => $_) {
            foreach (ModuleActions::of($module) as $key => $entry) {
                // `"apikey": true` on the action opens its route to API keys
                $open = ! empty($entry['apikey']) ? ['apikey'] : [];
                Route::prefix('api')->middleware(['api', 'auth:sanctum', ...$open, "permission:{$module}.{$key}"])
                    ->post(Str::kebab($module).'/{uuid}/'.Str::kebab($key), [ModuleActionController::class, 'run'])
                    ->defaults('p84', ['module' => $module, 'key' => $key]);
            }
        }
    }
}
