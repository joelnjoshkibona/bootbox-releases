<?php

use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.list'])->get('/request-type-steps/list', [RequestTypeStepsController::class, 'listRequestTypeSteps']);
Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.bulkAction'])->post('/request-type-steps/bulk-action', [RequestTypeStepsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.create'])->post('/request-type-steps/create', [RequestTypeStepsController::class, 'createRequestTypeSteps']);

Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.view'])->get('/request-type-steps/{uuid}/view', [RequestTypeStepsController::class, 'viewRequestTypeSteps']);

Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.edit'])->put('/request-type-steps/{uuid}/edit', [RequestTypeStepsController::class, 'editRequestTypeSteps']);

Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.delete'])->delete('/request-type-steps/{uuid}/delete', [RequestTypeStepsController::class, 'deleteRequestTypeSteps']);

Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.delete'])->get('/request-type-steps/{uuid}/delete/check', [RequestTypeStepsController::class, 'deleteCheckRequestTypeSteps']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]
// [generator:region:hand-routes:start]
// [generator:region:hand-routes:end]

Route::middleware(['auth:sanctum', 'permission:RequestTypeSteps.view'])->get('/request-type-steps/{uuid}/activity', [RequestTypeStepsController::class, 'activityHistory']);
