<?php

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:ApprovalDelegations.list'])->get('/approval-delegations/list', [ApprovalDelegationsController::class, 'listApprovalDelegations']);

Route::middleware(['auth:sanctum', 'permission:ApprovalDelegations.create'])->post('/approval-delegations/create', [ApprovalDelegationsController::class, 'createApprovalDelegations']);

Route::middleware(['auth:sanctum', 'permission:ApprovalDelegations.view'])->get('/approval-delegations/{uuid}/view', [ApprovalDelegationsController::class, 'viewApprovalDelegations']);

Route::middleware(['auth:sanctum', 'permission:ApprovalDelegations.edit'])->put('/approval-delegations/{uuid}/edit', [ApprovalDelegationsController::class, 'editApprovalDelegations']);

Route::middleware(['auth:sanctum', 'permission:ApprovalDelegations.delete'])->delete('/approval-delegations/{uuid}/delete', [ApprovalDelegationsController::class, 'deleteApprovalDelegations']);

Route::middleware(['auth:sanctum', 'permission:ApprovalDelegations.delete'])->get('/approval-delegations/{uuid}/delete/check', [ApprovalDelegationsController::class, 'deleteCheckApprovalDelegations']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]
// [generator:region:hand-routes:start]
// End a delegation now. The Owner, an Admin, the delegator or the delegate; checked inside.
Route::middleware(['auth:sanctum'])->post('/approval-delegations/{uuid}/end', [ApprovalDelegationsController::class, 'end']);
// the delegate answers; anyone sees the ones to and from them (checked inside: no permission needed to be asked)
Route::middleware(['auth:sanctum'])->get('/approval-delegations/mine', [ApprovalDelegationsController::class, 'mine']);
Route::middleware(['auth:sanctum'])->post('/approval-delegations/{uuid}/accept', [ApprovalDelegationsController::class, 'accept']);
Route::middleware(['auth:sanctum'])->post('/approval-delegations/{uuid}/decline', [ApprovalDelegationsController::class, 'decline']);
// [generator:region:hand-routes:end]

Route::middleware(['auth:sanctum', 'permission:ApprovalDelegations.view'])->get('/approval-delegations/{uuid}/activity', [ApprovalDelegationsController::class, 'activityHistory']);
