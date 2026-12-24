<?php

use App\Modules\Kernel\Messages\Notifications\NotificationsController;
use Illuminate\Support\Facades\Route;

// =============================================================================
// My Notifications — end-user endpoints (auth only, no permission gate)
// =============================================================================

Route::middleware(['auth:sanctum'])
    ->get('/my-notifications', [NotificationsController::class, 'myNotifications']);

Route::middleware(['auth:sanctum'])
    ->get('/my-notifications/unread-count', [NotificationsController::class, 'unreadCount']);

Route::middleware(['auth:sanctum'])
    ->put('/notifications/{uuid}/mark-read', [NotificationsController::class, 'markReadNotifications']);

Route::middleware(['auth:sanctum'])
    ->put('/my-notifications/mark-all-read', [NotificationsController::class, 'markAllReadNotifications']);

// "Request access" -- any signed-in member of the organization may ask its owners and admins.
Route::middleware(['auth:sanctum'])
    ->post('/access-requests', [NotificationsController::class, 'requestAccess']);

// =============================================================================
// Notification log — admin read endpoints
// =============================================================================

// Create and edit are not exposed. Notifications are produced exclusively by
// NotificationDispatchService — a manual create would inject forged system messages.
// Editing a delivered notification tampers with the immutable audit trail.

Route::middleware(['auth:sanctum', 'permission:Notifications.list'])
    ->get('/notifications/list', [NotificationsController::class, 'listNotifications']);

Route::middleware(['auth:sanctum', 'permission:Notifications.view'])
    ->get('/notifications/stats', [NotificationsController::class, 'statsNotifications']);

Route::middleware(['auth:sanctum', 'permission:Notifications.view'])
    ->get('/notifications/{uuid}/view', [NotificationsController::class, 'viewNotifications']);

// Delete is kept for inbox dismissal — service layer must enforce ownership.
Route::middleware(['auth:sanctum', 'permission:Notifications.delete'])
    ->get('/notifications/{uuid}/delete/check', [NotificationsController::class, 'deleteCheckNotifications']);

Route::middleware(['auth:sanctum', 'permission:Notifications.delete'])
    ->delete('/notifications/{uuid}/delete', [NotificationsController::class, 'deleteNotifications']);

// =============================================================================
// Rules: which notifications this organization sends (switched for this organization only)
// =============================================================================

Route::middleware(['auth:sanctum', 'permission:Notifications.manage'])
    ->get('/notifications/rules', [NotificationsController::class, 'rules']);
Route::middleware(['auth:sanctum', 'permission:Notifications.manage'])
    ->put('/notifications/rules/{key}', [NotificationsController::class, 'switchRule'])->where('key', '[a-z0-9_.]+');
