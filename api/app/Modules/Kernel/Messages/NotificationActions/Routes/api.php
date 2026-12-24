<?php

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsController;
use Illuminate\Support\Facades\Route;

// Notification action keys (auth.otp_sent, user.registered, etc.) are hardcoded
// strings in service classes. A UI-created key produces an orphaned record no
// code ever dispatches until a developer also writes the matching
// NotificationDispatchService::dispatch() call site -- `create` is routed
// specifically as a developer-facing authoring convenience for that workflow
// (gated on `NotificationActions.create`, deliberately never granted beyond a
// fully-trusted role that can write that follow-up code -- currently only the
// single seeded Developer role has it). Deleting a key, by contrast, silently
// breaks notification delivery for whatever ALREADY calls it, with no runtime
// error -- dispatch succeeds, nothing sends -- so deleteCheck, delete, and
// bulk-action stay deliberately NOT routed; the Controller/Service classes
// still exist (used internally by the seeder/tests) but are unreachable via
// HTTP.

Route::middleware(['auth:sanctum', 'permission:NotificationActions.list'])
    ->get('/notification-actions/list', [NotificationActionsController::class, 'listNotificationActions']);

Route::middleware(['auth:sanctum', 'permission:NotificationActions.view'])
    ->get('/notification-actions/{uuid}/view', [NotificationActionsController::class, 'viewNotificationActions']);

Route::middleware(['auth:sanctum', 'permission:NotificationActions.edit'])
    ->put('/notification-actions/{uuid}/edit', [NotificationActionsController::class, 'editNotificationActions']);

// [generator:region:custom-routes:start]
Route::middleware(['auth:sanctum', 'permission:NotificationActions.create'])
    ->post('/notification-actions/create', [NotificationActionsController::class, 'createNotificationActions']);
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:NotificationActions.view'])->get('/notification-actions/{uuid}/activity', [NotificationActionsController::class, 'activityHistory']);
