<?php

use App\Modules\Core\Approvals\RequestTypes\RequestTypesController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:RequestTypes.list'])->get('/request-types/list', [RequestTypesController::class, 'listRequestTypes']);
Route::middleware(['auth:sanctum', 'permission:RequestTypes.bulkAction'])->post('/request-types/bulk-action', [RequestTypesController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:RequestTypes.create'])->post('/request-types/create', [RequestTypesController::class, 'createRequestTypes']);

Route::middleware(['auth:sanctum', 'permission:RequestTypes.view'])->get('/request-types/{uuid}/view', [RequestTypesController::class, 'viewRequestTypes']);

Route::middleware(['auth:sanctum', 'permission:RequestTypes.edit'])->put('/request-types/{uuid}/edit', [RequestTypesController::class, 'editRequestTypes']);

Route::middleware(['auth:sanctum', 'permission:RequestTypes.delete'])->delete('/request-types/{uuid}/delete', [RequestTypesController::class, 'deleteRequestTypes']);

Route::middleware(['auth:sanctum', 'permission:RequestTypes.delete'])->get('/request-types/{uuid}/delete/check', [RequestTypesController::class, 'deleteCheckRequestTypes']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]
// [generator:region:hand-routes:start]
// The workflow editor. Literal paths before {uuid} ones.
Route::middleware(['auth:sanctum', 'permission:RequestTypes.list'])->get('/request-types/actions', [RequestTypesController::class, 'actions']);
Route::middleware(['auth:sanctum', 'permission:RequestTypes.edit'])->post('/request-types/actions/{code}/active', [RequestTypesController::class, 'setActionActive'])->where('code', '[A-Za-z0-9_.]+');
Route::middleware(['auth:sanctum', 'permission:RequestTypes.list'])->get('/request-types/approver-options', [RequestTypesController::class, 'approverOptions']);
Route::middleware(['auth:sanctum', 'permission:RequestTypes.list'])->post('/request-types/preview', [RequestTypesController::class, 'preview']);
Route::middleware(['auth:sanctum', 'permission:RequestTypes.edit'])->post('/request-types/{uuid}/active', [RequestTypesController::class, 'setActive']);
// [generator:region:hand-routes:end]

Route::middleware(['auth:sanctum', 'permission:RequestTypes.view'])->get('/request-types/{uuid}/activity', [RequestTypesController::class, 'activityHistory']);
