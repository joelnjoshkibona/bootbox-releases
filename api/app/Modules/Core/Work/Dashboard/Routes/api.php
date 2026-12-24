<?php

use App\Modules\Core\Work\Dashboard\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->group(function () {
    // stats() itself stays open to every signed-in user -- only its
    // row-level recent_activity/recent_errors feeds are internally gated
    // on Logs.list (see DashboardController::stats()).
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
    Route::get('/dashboard/figures', [DashboardController::class, 'figures']);
});

// Each widget's underlying data belongs to a real module (Notifications,
// the queue) -- these had no permission check at all beyond plain
// auth:sanctum, so every signed-in user saw them regardless of whether
// they could otherwise list that module's own records.
Route::middleware(['auth:sanctum', 'permission:Notifications.list'])->group(function () {
    Route::get('/dashboard/widgets/notifications-daily', [DashboardController::class, 'widgetNotificationsDaily']);
    Route::get('/dashboard/widgets/notification-channels', [DashboardController::class, 'widgetNotificationChannels']);
});

Route::middleware(['auth:sanctum', 'permission:QueueManager.list'])->group(function () {
    Route::get('/dashboard/widgets/queue-daily', [DashboardController::class, 'widgetQueueDaily']);
    Route::get('/dashboard/widgets/queue-status', [DashboardController::class, 'widgetQueueStatus']);
});

Route::middleware(['auth:sanctum', 'permission:Requests.list'])->group(function () {
    Route::get('/dashboard/widgets/pending-approvals', [DashboardController::class, 'widgetPendingApprovals']);
});
