<?php

use App\Modules\Kernel\Content\Statuses\StatusesController;
use Illuminate\Support\Facades\Route;

// Statuses are seeded constants (ACTIVE=1, PENDING=2, INACTIVE=3) hardcoded in
// StatusesModel. Create and delete are not exposed — a UI-created status is never
// referenced by any code, and deleting a system status collapses auth and user lifecycle.

Route::middleware(['auth:sanctum', 'permission:Statuses.list'])->get('/statuses/list', [StatusesController::class, 'listStatuses']);

Route::middleware(['auth:sanctum', 'permission:Statuses.view'])->get('/statuses/{uuid}/view', [StatusesController::class, 'viewStatuses']);

Route::middleware(['auth:sanctum', 'permission:Statuses.edit'])->put('/statuses/{uuid}/edit', [StatusesController::class, 'editStatuses']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:Statuses.view'])->get('/statuses/{uuid}/activity', [StatusesController::class, 'activityHistory']);
