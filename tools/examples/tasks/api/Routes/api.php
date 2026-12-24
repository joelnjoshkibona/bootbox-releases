<?php

use App\Modules\Custom\Work\Tasks\Services\TasksCsv;
use App\Modules\Custom\Work\Tasks\TasksController;
use App\Platform\Support\Export\ListExportController;
use Illuminate\Support\Facades\Route;

// Loaded under /api by the module loader. Each route names its permission.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/tasks/list', [TasksController::class, 'list'])->middleware('permission:Tasks.list');
    Route::match(['get', 'post'], '/tasks/list/export', ListExportController::class)->defaults('csv', TasksCsv::class)->middleware('permission:Tasks.list'); // the whole view as CSV: GET at once, POST as a run
    Route::post('/tasks/bulk-action', [TasksController::class, 'bulkAction'])->middleware('permission:Tasks.bulkAction');
    Route::post('/tasks/create', [TasksController::class, 'create'])->middleware('permission:Tasks.create');
    Route::get('/tasks/{uuid}/view', [TasksController::class, 'view'])->middleware('permission:Tasks.view');
    Route::put('/tasks/{uuid}/edit', [TasksController::class, 'edit'])->middleware('permission:Tasks.edit');
    Route::get('/tasks/{uuid}/delete/check', [TasksController::class, 'deleteCheck'])->middleware('permission:Tasks.delete');
    Route::delete('/tasks/{uuid}/delete', [TasksController::class, 'delete'])->middleware('permission:Tasks.delete');
    Route::get('/tasks/{uuid}/activity', [TasksController::class, 'activityHistory'])->middleware('permission:Tasks.view');
});
