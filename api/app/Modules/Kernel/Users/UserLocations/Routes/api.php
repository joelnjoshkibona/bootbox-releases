<?php

use App\Modules\Kernel\Users\UserLocations\UserLocationsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:UserLocations.list'])->get('/user-locations/list', [UserLocationsController::class, 'listUserLocations']);
Route::middleware(['auth:sanctum', 'permission:UserLocations.bulkAction'])->post('/user-locations/bulk-action', [UserLocationsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:UserLocations.create'])->post('/user-locations/create', [UserLocationsController::class, 'createUserLocations']);

Route::middleware(['auth:sanctum', 'permission:UserLocations.view'])->get('/user-locations/{uuid}/view', [UserLocationsController::class, 'viewUserLocations']);

Route::middleware(['auth:sanctum', 'permission:UserLocations.edit'])->put('/user-locations/{uuid}/edit', [UserLocationsController::class, 'editUserLocations']);

Route::middleware(['auth:sanctum', 'permission:UserLocations.delete'])->delete('/user-locations/{uuid}/delete', [UserLocationsController::class, 'deleteUserLocations']);

Route::middleware(['auth:sanctum', 'permission:UserLocations.delete'])->get('/user-locations/{uuid}/delete/check', [UserLocationsController::class, 'deleteCheckUserLocations']);

// [generator:region:custom-routes:start]

// Manage roles for a user-location (JSON column update)
Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])->post('/user-locations/{uuid}/manage-roles', [UserLocationsController::class, 'manageRoles']);

// Manage permissions for a user-location (JSON column update)
Route::middleware(['auth:sanctum', 'permission:Users.managePermissions'])->post('/user-locations/{uuid}/manage-permissions', [UserLocationsController::class, 'managePermissions']);
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:UserLocations.view'])->get('/user-locations/{uuid}/activity', [UserLocationsController::class, 'activityHistory']);
