<?php

use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatusesController;
use Illuminate\Support\Facades\Route;

// any member reads a workflow's statuses; relabeling and reset are Settings.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/workflow-statuses', [WorkflowStatusesController::class, 'list']);
    Route::get('/workflow-statuses/workflows', [WorkflowStatusesController::class, 'workflows']);
    Route::patch('/workflow-statuses/{workflow}/{id}', [WorkflowStatusesController::class, 'edit'])->middleware('permission:Settings.edit')->whereNumber('id');
    Route::post('/workflow-statuses/{workflow}/reset', [WorkflowStatusesController::class, 'reset'])->middleware('permission:Settings.edit');
});
