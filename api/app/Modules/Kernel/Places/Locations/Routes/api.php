<?php

use App\Modules\Kernel\Places\Locations\LocationsController;
use App\Modules\Kernel\Places\Locations\Middlewares\WithinReach;
use App\Modules\Kernel\Places\Locations\Services\LocationUsersCsv;
use App\Platform\Support\Export\ListExportController;
use Illuminate\Support\Facades\Route;

// Add Routes here

// A user reaches their own locations and everything below them (WithinReach).
Route::middleware(WithinReach::class)->group(function () {
    Route::middleware(['auth:sanctum', 'permission:Locations.list'])->get('/locations/list', [LocationsController::class, 'listLocations']);
    Route::middleware(['auth:sanctum', 'permission:Locations.bulkAction'])->post('/locations/bulk-action', [LocationsController::class, 'bulkAction']);

    Route::middleware(['auth:sanctum', 'permission:Locations.create'])->post('/locations/create', [LocationsController::class, 'createLocations']);

    Route::middleware(['auth:sanctum', 'permission:Locations.view'])->get('/locations/{uuid}/view', [LocationsController::class, 'viewLocations']);

    Route::middleware(['auth:sanctum', 'permission:Locations.edit'])->put('/locations/{uuid}/edit', [LocationsController::class, 'editLocations']);

    Route::middleware(['auth:sanctum', 'permission:Locations.delete'])->delete('/locations/{uuid}/delete', [LocationsController::class, 'deleteLocations']);

    Route::middleware(['auth:sanctum', 'permission:Locations.delete'])->get('/locations/{uuid}/delete/check', [LocationsController::class, 'deleteCheckLocations']);

    // [generator:region:custom-routes:start]
    Route::middleware(['auth:sanctum', 'permission:UserLocations.list'])->get('/locations/{uuid}/user-locations/list', [LocationsController::class, 'listUserLocations']);
    Route::middleware(['auth:sanctum', 'permission:UserLocations.view'])->get('/locations/{uuid}/user-locations/{itemUuid}/view', [LocationsController::class, 'viewUserLocations']);
    Route::middleware(['auth:sanctum', 'permission:UserLocations.delete'])->delete('/locations/{uuid}/user-locations/{itemUuid}/delete', [LocationsController::class, 'deleteUserLocations']);
    Route::middleware(['auth:sanctum', 'permission:UserLocations.delete'])->get('/locations/{uuid}/user-locations/{itemUuid}/delete/check', [LocationsController::class, 'deleteCheckUserLocations']);

    // Locations: users at a location, assignments and the live permission preview
    Route::middleware(['auth:sanctum', 'permission:Locations.view'])->get('/locations/{uuid}/users', [LocationsController::class, 'locationUsers']);
    Route::middleware(['auth:sanctum', 'permission:Locations.view'])->match(['get', 'post'], '/locations/{uuid}/users/export', [ListExportController::class, '__invoke'])->defaults('csv', LocationUsersCsv::class); // the whole view as CSV: GET at once, POST as a run
    Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])->post('/locations/{uuid}/assignments', [LocationsController::class, 'assignLocations']);
    Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])->post('/locations/{uuid}/permissions-preview', [LocationsController::class, 'previewLocations']);
    Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])->put('/user-locations/{uuid}', [LocationsController::class, 'updateAssignment']);
    Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])->delete('/user-locations/{uuid}', [LocationsController::class, 'removeAssignment']);
    Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])->post('/user-locations/{uuid}/permissions-preview', [LocationsController::class, 'previewAssignment']);
    // [generator:region:custom-routes:end]

    Route::middleware(['auth:sanctum', 'permission:Locations.view'])->get('/locations/{uuid}/activity', [LocationsController::class, 'activityHistory']);
});
