<?php

use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.list'])->get('/notification-subscriptions/list', [NotificationSubscriptionsController::class, 'listNotificationSubscriptions']);
Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.bulkAction'])->post('/notification-subscriptions/bulk-action', [NotificationSubscriptionsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.create'])->post('/notification-subscriptions/create', [NotificationSubscriptionsController::class, 'createNotificationSubscriptions']);

Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.view'])->get('/notification-subscriptions/{uuid}/view', [NotificationSubscriptionsController::class, 'viewNotificationSubscriptions']);

Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.edit'])->put('/notification-subscriptions/{uuid}/edit', [NotificationSubscriptionsController::class, 'editNotificationSubscriptions']);

Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.delete'])->delete('/notification-subscriptions/{uuid}/delete', [NotificationSubscriptionsController::class, 'deleteNotificationSubscriptions']);

Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.delete'])->get('/notification-subscriptions/{uuid}/delete/check', [NotificationSubscriptionsController::class, 'deleteCheckNotificationSubscriptions']);

// [generator:region:custom-routes:start]

// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:NotificationSubscriptions.view'])->get('/notification-subscriptions/{uuid}/activity', [NotificationSubscriptionsController::class, 'activityHistory']);
