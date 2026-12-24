<?php

namespace App\Platform\Modules;

use App\Platform\Http\Middleware\ChildOfParent;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * a child module declares the tab it adds to a parent's page, in its own module.json, and the tab's routes go to
 * its own controller: everything about the tab is in the child's folder and the parent is never touched.
 *
 *   TaskNotes/module.json:  "tab_on": { "Tasks": { "key": "notes", "via": "task_id", "tab": "Notes" } }
 *
 * gives /api/tasks/{parent}/notes/list, /create, /{uuid}/view, /{uuid}/edit, /{uuid}/delete/check and /{uuid}/delete,
 * each guarded by the child's own permission (TaskNotes.list, .create, .view, .edit, .delete).
 */
class ChildRoutes
{
    public static function register(): void
    {
        $enabled = ModuleRegistry::enabled();
        foreach ($enabled as $childKey => $module) {
            foreach ($module['manifest']['tab_on'] ?? [] as $parent => $tab) {
                if (! isset($enabled[$parent])) {
                    continue; // the parent is switched off: so is its tab
                }
                $controller = $module['namespace']."\\{$childKey}Controller";
                if (! class_exists($controller)) {
                    continue;
                }
                $base = Str::kebab($parent).'/{parent}/'.Str::kebab($tab['key']);
                Route::prefix('api')->middleware(['api', 'auth:sanctum', ChildOfParent::class.":{$parent},{$tab['via']}"])->group(function () use ($base, $controller, $childKey) {
                    Route::get("{$base}/list", [$controller, 'list'])->middleware("permission:{$childKey}.list");
                    Route::post("{$base}/create", [$controller, 'create'])->middleware("permission:{$childKey}.create");
                    Route::get("{$base}/{uuid}/view", [$controller, 'view'])->middleware("permission:{$childKey}.view");
                    Route::put("{$base}/{uuid}/edit", [$controller, 'edit'])->middleware("permission:{$childKey}.edit");
                    Route::get("{$base}/{uuid}/delete/check", [$controller, 'deleteCheck'])->middleware("permission:{$childKey}.delete");
                    Route::delete("{$base}/{uuid}/delete", [$controller, 'delete'])->middleware("permission:{$childKey}.delete");
                });
            }
        }
    }
}
