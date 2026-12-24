<?php

use App\Modules\Kernel\Access\Roles\Middlewares\HideDeveloperRole;
use App\Modules\Kernel\Access\Roles\RolesController;
use App\Modules\Kernel\Access\Roles\Services\RoleHoldersCsv;
use App\Platform\Support\Export\ListExportController;
use Illuminate\Support\Facades\Route;

// Add Routes here

// The Developer role is never shown to or changed by an organization (HideDeveloperRole).
Route::middleware(HideDeveloperRole::class)->group(function () {
    Route::middleware(['auth:sanctum', 'permission:Roles.list'])->get('/roles/list', [RolesController::class, 'listRoles']);
    Route::middleware(['auth:sanctum', 'permission:Roles.bulkAction'])->post('/roles/bulk-action', [RolesController::class, 'bulkAction']);

    Route::middleware(['auth:sanctum', 'permission:Roles.create'])->post('/roles/create', [RolesController::class, 'createRoles']);

    Route::middleware(['auth:sanctum', 'permission:Roles.view'])->get('/roles/{uuid}/view', [RolesController::class, 'viewRoles']);

    Route::middleware(['auth:sanctum', 'permission:Roles.edit'])->put('/roles/{uuid}/edit', [RolesController::class, 'editRoles']);

    Route::middleware(['auth:sanctum', 'permission:Roles.delete'])->delete('/roles/{uuid}/delete', [RolesController::class, 'deleteRoles']);

    Route::middleware(['auth:sanctum', 'permission:Roles.delete'])->get('/roles/{uuid}/delete/check', [RolesController::class, 'deleteCheckRoles']);

    // [generator:region:custom-routes:start]

    // Role permissions management
    Route::middleware(['auth:sanctum', 'permission:Roles.edit'])->post('/roles/{uuid}/manage-permissions', [RolesController::class, 'managePermissions']);

    Route::middleware(['auth:sanctum', 'permission:Roles.view'])->get('/roles/{uuid}/permissions-list', [RolesController::class, 'permissionsList']);

    // Delegation: user-locations carrying this role (matches the same permission
    // gate /locations/{uuid}/user-locations/list already uses for the same kind
    // of cross-module read).
    Route::middleware(['auth:sanctum', 'permission:UserLocations.list'])->get('/roles/{uuid}/user-locations', [RolesController::class, 'userLocations']);
    // Holders, catalog, staged permission save, duplicate.
    // the main roles (names and descriptions) for the pickers any member may see (invite, View as).
    Route::middleware(['auth:sanctum'])->get('/roles/main', [RolesController::class, 'mainRoles']);
    Route::middleware(['auth:sanctum', 'permission:Roles.list'])->get('/roles/catalog', [RolesController::class, 'catalog']);
    Route::middleware(['auth:sanctum', 'permission:Roles.list'])->get('/roles/{uuid}/holders', [RolesController::class, 'holders']);
    Route::middleware(['auth:sanctum', 'permission:Roles.list'])->match(['get', 'post'], '/roles/{uuid}/holders/export', [ListExportController::class, '__invoke'])->defaults('csv', RoleHoldersCsv::class); // the whole view as CSV: GET at once, POST as a run
    Route::middleware(['auth:sanctum', 'permission:Roles.edit'])->put('/roles/{uuid}/permissions', [RolesController::class, 'updatePermissions']);
    Route::middleware(['auth:sanctum', 'permission:Roles.create'])->post('/roles/{uuid}/duplicate', [RolesController::class, 'duplicate']);
    // [generator:region:custom-routes:end]

    Route::middleware(['auth:sanctum', 'permission:Roles.view'])->get('/roles/{uuid}/activity', [RolesController::class, 'activityHistory']);
});
