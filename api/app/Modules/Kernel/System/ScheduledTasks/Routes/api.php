<?php

use App\Modules\Kernel\System\ScheduledTasks\ScheduledTasksController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'permission:ScheduledTasks.list'])
    ->match(['get', 'post'], '/scheduled-tasks/runs', [ScheduledTasksController::class, 'listRuns']);

Route::middleware(['auth:sanctum', 'permission:ScheduledTasks.view'])
    ->get('/scheduled-tasks/runs/{id}/view', [ScheduledTasksController::class, 'viewRun']);

Route::middleware(['auth:sanctum', 'permission:ScheduledTasks.list'])
    ->get('/scheduled-tasks/upcoming', [ScheduledTasksController::class, 'upcoming']);

Route::middleware(['auth:sanctum', 'permission:ScheduledTasks.list'])
    ->get('/scheduled-tasks/health', [ScheduledTasksController::class, 'health']);
