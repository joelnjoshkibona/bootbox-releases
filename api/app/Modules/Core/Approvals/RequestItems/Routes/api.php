<?php

use App\Modules\Core\Approvals\RequestItems\RequestItemsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:RequestItems.list'])->get('/request-items/list', [RequestItemsController::class, 'listRequestItems']);
Route::middleware(['auth:sanctum', 'permission:RequestItems.bulkAction'])->post('/request-items/bulk-action', [RequestItemsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:RequestItems.create'])->post('/request-items/create', [RequestItemsController::class, 'createRequestItems']);

Route::middleware(['auth:sanctum', 'permission:RequestItems.view'])->get('/request-items/{uuid}/view', [RequestItemsController::class, 'viewRequestItems']);

Route::middleware(['auth:sanctum', 'permission:RequestItems.edit'])->put('/request-items/{uuid}/edit', [RequestItemsController::class, 'editRequestItems']);

Route::middleware(['auth:sanctum', 'permission:RequestItems.delete'])->delete('/request-items/{uuid}/delete', [RequestItemsController::class, 'deleteRequestItems']);

Route::middleware(['auth:sanctum', 'permission:RequestItems.delete'])->get('/request-items/{uuid}/delete/check', [RequestItemsController::class, 'deleteCheckRequestItems']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]
// [generator:region:hand-routes:start]
// [generator:region:hand-routes:end]

Route::middleware(['auth:sanctum', 'permission:RequestItems.view'])->get('/request-items/{uuid}/activity', [RequestItemsController::class, 'activityHistory']);
