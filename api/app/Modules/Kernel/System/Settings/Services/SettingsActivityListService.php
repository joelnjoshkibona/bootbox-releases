<?php

namespace App\Modules\Kernel\System\Settings\Services;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Services\BaseActivityListService;

/**
 * SettingsActivityListService
 *
 * Activity history service for the Settings module.
 * Extends BaseActivityListService for common activity history functionality.
 *
 * Usage:
 *   $result = SettingsActivityListService::execute(['uuid' => $uuid, 'page' => 1]);
 */
class SettingsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return SettingsModel::class;
    }
}
