<?php

use App\Modules\Kernel\System\Queue\QueueManagerController;
use Illuminate\Support\Facades\Route;

// All QueueManager routes require auth + QueueManager.list permission
Route::middleware(['auth:sanctum', 'permission:QueueManager.list'])
    ->get('/queue-manager/types', [QueueManagerController::class, 'listTypes']);

Route::middleware(['auth:sanctum', 'permission:QueueManager.list'])
    ->match(['get', 'post'], '/queue-manager/runs', [QueueManagerController::class, 'listRuns']);

Route::middleware(['auth:sanctum', 'permission:QueueManager.view'])
    ->get('/queue-manager/runs/{uuid}/view', [QueueManagerController::class, 'viewRun']);

Route::middleware(['auth:sanctum', 'permission:QueueManager.list'])
    ->get('/queue-manager/stats', [QueueManagerController::class, 'stats']);

// Dispatch and retry require elevated permission
Route::middleware(['auth:sanctum', 'permission:QueueManager.create'])
    ->post('/queue-manager/dispatch', [QueueManagerController::class, 'dispatch']);

Route::middleware(['auth:sanctum', 'permission:QueueManager.create'])
    ->post('/queue-manager/runs/{uuid}/retry', [QueueManagerController::class, 'retry']);
