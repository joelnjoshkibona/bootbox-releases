<?php

use App\Modules\Kernel\Users\Users\UsersController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:Users.list'])->get('/users/list', [UsersController::class, 'listUsers']);
Route::middleware(['auth:sanctum', 'permission:Users.bulkAction'])->post('/users/bulk-action', [UsersController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:Users.create'])->post('/users/create', [UsersController::class, 'createUsers']);

Route::middleware(['auth:sanctum', 'permission:Users.view'])->get('/users/{uuid}/view', [UsersController::class, 'viewUsers']);

Route::middleware(['auth:sanctum', 'permission:Users.edit'])->put('/users/{uuid}/edit', [UsersController::class, 'editUsers']);

Route::middleware(['auth:sanctum', 'permission:Users.delete'])->delete('/users/{uuid}/delete', [UsersController::class, 'deleteUsers']);

Route::middleware(['auth:sanctum', 'permission:Users.delete'])->get('/users/{uuid}/delete/check', [UsersController::class, 'deleteCheckUsers']);

Route::middleware(['auth:sanctum', 'permission:Users.list'])->get('/users/list/export', [UsersController::class, 'exportUsers']);

// direct grants ("give only this user") on the user's primary row in the organization.
Route::middleware(['auth:sanctum', 'permission:Users.managePermissions'])->post('/users/{uuid}/direct-grants', [UsersController::class, 'grantDirect']);
Route::middleware(['auth:sanctum', 'permission:Users.managePermissions'])->delete('/users/{uuid}/direct-grants/{permission}', [UsersController::class, 'revokeDirect']);

// [generator:region:custom-routes:start]
// users: invite by email or phone and the main role of a member
Route::middleware(['auth:sanctum', 'permission:Users.create'])->post('/users/invite', [UsersController::class, 'invite']);
Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])->put('/users/{uuid}/main-role', [UsersController::class, 'changeMainRole']);
// User-scoped log endpoints — user_id filter applied server-side
Route::middleware(['auth:sanctum', 'permission:Logs.list'])
    ->get('/users/{uuid}/activity-logs', [UsersController::class, 'activityLogs']);

Route::middleware(['auth:sanctum', 'permission:Logs.list'])
    ->get('/users/{uuid}/request-logs', [UsersController::class, 'requestLogs']);

// User locations with roles/permissions data
Route::middleware(['auth:sanctum', 'permission:Users.view'])
    ->get('/users/{uuid}/locations', [UsersController::class, 'userLocations']);

// Delegation: user locations + all available roles (unpaginated)
Route::middleware(['auth:sanctum', 'permission:Users.view'])
    ->get('/users/{uuid}/location-roles-data', [UsersController::class, 'locationRolesData']);

// Delegation: user locations + all available permissions (unpaginated)
Route::middleware(['auth:sanctum', 'permission:Users.view'])
    ->get('/users/{uuid}/location-permissions-data', [UsersController::class, 'locationPermissionsData']);

// Unified delegation: locations + roles + permissions (unpaginated)
Route::middleware(['auth:sanctum', 'permission:Users.view'])
    ->get('/users/{uuid}/location-access-data', [UsersController::class, 'locationAccessData']);

// Out of the organization, from all of its locations; the account stays
Route::middleware(['auth:sanctum', 'permission:Users.manageRoles'])
    ->post('/users/{uuid}/remove-from-organization', [UsersController::class, 'removeFromOrganization']);

// Manage location assignments (assign/unassign/set_primary)
Route::middleware(['auth:sanctum', 'permission:Users.edit'])
    ->post('/users/{uuid}/manage-locations', [UsersController::class, 'manageLocations']);
Route::middleware(['auth:sanctum', 'permission:Users.forceResetPassword'])->post('/users/{uuid}/force-reset-password', [UsersController::class, 'viewForceResetPassword']);
Route::middleware(['auth:sanctum', 'permission:Users.resendInvitation'])->post('/users/{uuid}/resend-invitation', [UsersController::class, 'viewResendInvitation']);
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:Users.view'])->get('/users/{uuid}/activity', [UsersController::class, 'activityHistory']);
