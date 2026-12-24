<?php

use App\Modules\Kernel\System\Settings\SettingsController;
use Illuminate\Support\Facades\Route;

// ── Public (no auth) ──────────────────────────────────────────────────────────
// Returns only is_public=true settings (e.g., for login page branding)
Route::get('/settings/public', [SettingsController::class, 'publicSettings']);

// ── Authenticated ─────────────────────────────────────────────────────────────

// Admin flat list (paginated, filterable)
Route::middleware(['auth:sanctum', 'permission:Settings.list'])
    ->get('/settings/list', [SettingsController::class, 'listSettings']);

// All groups with their settings (used by the tabbed settings page)
Route::middleware(['auth:sanctum', 'permission:Settings.list'])
    ->get('/settings/groups', [SettingsController::class, 'getGroups']);

// Single group — fetch
Route::middleware(['auth:sanctum', 'permission:Settings.list'])
    ->get('/settings/group/{group}', [SettingsController::class, 'getGroup']);

// Single group — bulk save (busts cache on success)
Route::middleware(['auth:sanctum', 'permission:Settings.edit'])
    ->put('/settings/group/{group}', [SettingsController::class, 'saveGroup']);

// Create a new setting's metadata -- developer-facing authoring convenience,
// not a general admin feature (see SettingsController's own docblock and
// SettingsCreateService's). Deliberately gated the same as everything else
// here via the permission system, never a hardcoded role check -- currently
// only the single seeded Developer role holds `Settings.create`.
Route::middleware(['auth:sanctum', 'permission:Settings.create'])
    ->post('/settings/create', [SettingsController::class, 'createSettings']);

// Single setting view
Route::middleware(['auth:sanctum', 'permission:Settings.view'])
    ->get('/settings/{uuid}/view', [SettingsController::class, 'viewSettings']);

// Single setting edit (busts cache on success)
Route::middleware(['auth:sanctum', 'permission:Settings.edit'])
    ->put('/settings/{uuid}/edit', [SettingsController::class, 'editSettings']);

// Activity history for a single setting
Route::middleware(['auth:sanctum', 'permission:Settings.view'])
    ->get('/settings/{uuid}/activity', [SettingsController::class, 'activityHistory']);
