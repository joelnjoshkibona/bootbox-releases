<?php

use App\Modules\Core\Approvals\Requests\ApprovalGateController;
use App\Modules\Core\Approvals\Requests\RequestsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:Requests.list'])->get('/requests/list', [RequestsController::class, 'listRequests']);

Route::middleware(['auth:sanctum', 'permission:Requests.view'])->get('/requests/{uuid}/view', [RequestsController::class, 'viewRequests']);

// [generator:region:custom-routes:start]
Route::middleware(['auth:sanctum', 'permission:Requests.act'])->post('/requests/{uuid}/act', [RequestsController::class, 'viewAct']);
// [generator:region:custom-routes:end]
// [generator:region:hand-routes:start]
// The generic approval gate behind useApprovalGate. The gated action's own permission is checked inside, at the subject's location.
Route::middleware(['auth:sanctum'])->get('/approvals/gate', [ApprovalGateController::class, 'check']);
Route::middleware(['auth:sanctum'])->post('/approvals/gate/requests', [ApprovalGateController::class, 'send']);
// The request page. Who may complete, cancel or remind is decided inside, per request.
Route::middleware(['auth:sanctum', 'permission:Requests.view'])->post('/requests/{uuid}/complete-step', [RequestsController::class, 'completeStep']);
Route::middleware(['auth:sanctum', 'permission:Requests.view'])->post('/requests/{uuid}/cancel', [RequestsController::class, 'cancel']);
Route::middleware(['auth:sanctum', 'permission:Requests.view'])->post('/requests/{uuid}/remind', [RequestsController::class, 'remind']);
Route::middleware(['auth:sanctum', 'permission:Requests.view'])->get('/requests/{uuid}/rows', [RequestsController::class, 'rows']);
Route::middleware(['auth:sanctum', 'permission:Requests.view'])->get('/requests/{uuid}/notifications', [RequestsController::class, 'notifications']);
// the signed-in user's own approval notification channels.
Route::middleware(['auth:sanctum'])->get('/my-notification-settings', [RequestsController::class, 'myNotificationSettings']);
Route::middleware(['auth:sanctum'])->put('/my-notification-settings', [RequestsController::class, 'saveMyNotificationSettings']);
// [generator:region:hand-routes:end]

Route::middleware(['auth:sanctum', 'permission:Requests.view'])->get('/requests/{uuid}/activity', [RequestsController::class, 'activityHistory']);
