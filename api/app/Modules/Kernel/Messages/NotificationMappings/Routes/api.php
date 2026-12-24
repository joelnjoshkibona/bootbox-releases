<?php

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsController;
use Illuminate\Support\Facades\Route;

// Delete is not exposed. Removing a mapping silently breaks its notification flow —
// NotificationDispatchService dispatches successfully but nothing sends, no error raised.
// Use the edit endpoint to deactivate (is_active = false) instead.

Route::middleware(['auth:sanctum', 'permission:NotificationMappings.list'])->get('/notification-mappings/list', [NotificationMappingsController::class, 'listNotificationMappings']);
Route::middleware(['auth:sanctum', 'permission:NotificationMappings.bulkAction'])->post('/notification-mappings/bulk-action', [NotificationMappingsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:NotificationMappings.create'])->post('/notification-mappings/create', [NotificationMappingsController::class, 'createNotificationMappings']);

Route::middleware(['auth:sanctum', 'permission:NotificationMappings.view'])->get('/notification-mappings/{uuid}/view', [NotificationMappingsController::class, 'viewNotificationMappings']);

Route::middleware(['auth:sanctum', 'permission:NotificationMappings.edit'])->put('/notification-mappings/{uuid}/edit', [NotificationMappingsController::class, 'editNotificationMappings']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:NotificationMappings.view'])->get('/notification-mappings/{uuid}/activity', [NotificationMappingsController::class, 'activityHistory']);
