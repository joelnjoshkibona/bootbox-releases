<?php

use App\Modules\Kernel\Access\Permissions\PermissionsController;
use Illuminate\Support\Facades\Route;

// Permissions are created exclusively via seeders — UI creation produces orphaned
// records not tied to any code path. Delete is also not exposed: removing a
// permission already assigned to roles silently strips access with no warning.

Route::middleware(['auth:sanctum', 'permission:Permissions.list'])
    ->get('/permissions/list', [PermissionsController::class, 'listPermissions']);

Route::middleware(['auth:sanctum', 'permission:Permissions.view'])
    ->get('/permissions/{uuid}/view', [PermissionsController::class, 'viewPermissions']);

Route::middleware(['auth:sanctum', 'permission:Permissions.edit'])
    ->put('/permissions/{uuid}/edit', [PermissionsController::class, 'editPermissions']);

Route::middleware(['auth:sanctum', 'permission:Permissions.view'])
    ->get('/permissions/{uuid}/activity', [PermissionsController::class, 'activityHistory']);

// Delegation: roles that have this permission.
Route::middleware(['auth:sanctum', 'permission:Roles.list'])
    ->get('/permissions/{uuid}/roles', [PermissionsController::class, 'roles']);

// Delegation: user-locations that effectively have this permission (via role
// or explicit grant, minus explicit deny) -- same permission gate
// /locations/{uuid}/user-locations/list already uses for the same kind of
// cross-module read.
Route::middleware(['auth:sanctum', 'permission:UserLocations.list'])
    ->get('/permissions/{uuid}/user-locations', [PermissionsController::class, 'userLocations']);
