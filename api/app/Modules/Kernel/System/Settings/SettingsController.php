<?php

namespace App\Modules\Kernel\System\Settings;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\System\Settings\Services\SettingsActivityListService;
use App\Modules\Kernel\System\Settings\Services\SettingsCreateService;
use App\Modules\Kernel\System\Settings\Services\SettingsEditService;
use App\Modules\Kernel\System\Settings\Services\SettingsGroupService;
use App\Modules\Kernel\System\Settings\Services\SettingsListService;
use App\Modules\Kernel\System\Settings\Services\SettingsViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller for Settings module API endpoints.
 *
 * Settings are not deleted through the API. Creation exists but is gated to
 * `Settings.create` -- a developer-facing authoring convenience for defining
 * a new setting's metadata via UI before writing the backend code that reads
 * it (`SettingsModel::getSetting('key')`), not a general admin feature (see
 * SettingsCreateService's own docblock). Every other setting is seeded once
 * and managed via value edits (single or bulk group save) thereafter.
 *
 * Endpoints:
 *   GET  /settings/public          — public settings, no auth
 *   GET  /settings/list            — paginated admin list
 *   GET  /settings/groups          — all groups with settings (tabbed UI)
 *   GET  /settings/group/{group}   — one group
 *   PUT  /settings/group/{group}   — bulk save group (busts cache)
 *   POST /settings/create          — create a new setting (Settings.create only)
 *   GET  /settings/{uuid}/view     — single setting
 *   PUT  /settings/{uuid}/edit     — single setting edit (busts cache)
 *   GET  /settings/{uuid}/activity — activity history
 */
class SettingsController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = SettingsActivityListService::class;

    /**
     * GET /api/settings/public — no auth required.
     * Returns all is_public settings as a flat key→value map.
     */
    public function publicSettings(): JsonResponse
    {
        $result = app(SettingsGroupService::class)->executePublic();

        return response()->json($result, $result['code']);
    }

    /**
     * GET /api/settings/list — paginated list for admin use.
     */
    public function listSettings(Request $request): JsonResponse
    {
        $result = app(SettingsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * POST /api/settings/create — create a new setting's metadata.
     * Gated to `Settings.create` -- see this controller's own docblock.
     */
    public function createSettings(Request $request): JsonResponse
    {
        $result = app(SettingsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * GET /api/settings/groups — all groups with their settings.
     * Primary endpoint consumed by the tabbed settings page.
     */
    public function getGroups(): JsonResponse
    {
        $result = app(SettingsGroupService::class)->executeGroups();

        return response()->json($result, $result['code']);
    }

    /**
     * GET /api/settings/group/{group} — settings for a single group.
     */
    public function getGroup(string $group): JsonResponse
    {
        $result = app(SettingsGroupService::class)->executeGroup($group);

        return response()->json($result, $result['code']);
    }

    /**
     * PUT /api/settings/group/{group} — bulk save all settings for a group.
     * Busts the settings cache on success.
     */
    public function saveGroup(Request $request, string $group): JsonResponse
    {
        $result = app(SettingsGroupService::class)->executeSave($request->all(), $group);

        return response()->json($result, $result['code']);
    }

    /**
     * GET /api/settings/{uuid}/view — retrieve a single setting.
     */
    public function viewSettings(string $uuid): JsonResponse
    {
        $result = app(SettingsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * PUT /api/settings/{uuid}/edit — update a single setting value.
     * Busts the settings cache on success.
     */
    public function editSettings(Request $request, string $uuid): JsonResponse
    {
        $result = app(SettingsEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }
}
