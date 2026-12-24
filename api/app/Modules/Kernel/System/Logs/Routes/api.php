<?php

use App\Modules\Kernel\System\Logs\LogsController;
use App\Modules\Kernel\System\Logs\OrganizationActivityController;
use Illuminate\Support\Facades\Route;

// Activity Logs
Route::middleware(['auth:sanctum', 'permission:Logs.list'])
    ->match(['get', 'post'], '/logs/activity/list', [LogsController::class, 'listActivityLogs']);

Route::middleware(['auth:sanctum', 'permission:Logs.view'])
    ->get('/logs/activity/{uuid}/view', [LogsController::class, 'viewActivityLog']);

// The phone app reports its errors here, before sign-in too; throttled per address since it is open to the internet.
Route::middleware('throttle:60,1,app-errors')->post('/app-errors', [LogsController::class, 'createAppError']);

// Error Logs
Route::middleware(['auth:sanctum', 'permission:Logs.list'])
    ->match(['get', 'post'], '/logs/errors/list', [LogsController::class, 'listErrorLogs']);

Route::middleware(['auth:sanctum', 'permission:Logs.view'])
    ->get('/logs/errors/{uuid}/view', [LogsController::class, 'viewErrorLog']);

// Request Logs
Route::middleware(['auth:sanctum', 'permission:Logs.list'])
    ->match(['get', 'post'], '/logs/requests/list', [LogsController::class, 'listRequestLogs']);

Route::middleware(['auth:sanctum', 'permission:Logs.view'])
    ->get('/logs/requests/{uuid}/view', [LogsController::class, 'viewRequestLog']);

// Archives: the months moved out of the database
Route::middleware(['auth:sanctum', 'permission:Logs.list'])
    ->match(['get', 'post'], '/logs/archives/list', [LogsController::class, 'listArchives']);

Route::middleware(['auth:sanctum', 'permission:Logs.view'])
    ->get('/logs/archives/{uuid}/download', [LogsController::class, 'downloadArchive']);

// Timeline
Route::middleware(['auth:sanctum', 'permission:Logs.view'])
    ->get('/logs/timeline/{requestId}', [LogsController::class, 'getTimeline']);

// Live tail of storage/logs/laravel.log (Server-Sent Events)
Route::middleware(['auth:sanctum', 'permission:Logs.list'])
    ->get('/logs/stream', [LogsController::class, 'streamLog']);

// The organization's own activity log (the organization's data, held by Owner and Admin): scoped by activity_logs.organization_id.
Route::middleware(['auth:sanctum', 'permission:ActivityLogs.list'])
    ->match(['get', 'post'], '/activity/list', [OrganizationActivityController::class, 'list']);

Route::middleware(['auth:sanctum', 'permission:ActivityLogs.view'])
    ->get('/activity/{uuid}/view', [OrganizationActivityController::class, 'view']);
