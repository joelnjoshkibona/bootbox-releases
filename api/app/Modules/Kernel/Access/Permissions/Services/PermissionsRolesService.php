<?php

namespace App\Modules\Kernel\Access\Permissions\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Services\RolesListService;

/**
 * Delegation: which roles have this permission in their own `permissions`
 * JSON column. Mirrors LocationsUserLocationsService::list() exactly -- load
 * the parent, pre-scope a RolesModel query, hand it to the generic list
 * service (RolesListService already accepts a pre-scoped $query for this).
 */
class PermissionsRolesService
{
    public function list(string $uuid, array $params = []): array
    {
        $parent = PermissionsModel::where('uuid', $uuid)->firstOrFail();
        $query = RolesModel::query()->whereJsonContains('permissions', $parent->name);
        $export = filter_var($params['export'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $format = $params['format'] ?? 'csv';

        return app(RolesListService::class)->execute($params, $export, $format, $query);
    }
}
