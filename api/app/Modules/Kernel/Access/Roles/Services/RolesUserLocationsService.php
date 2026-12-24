<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsListService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;

/**
 * Delegation: which user-locations carry this role as their primary role_id.
 * Mirrors LocationsUserLocationsService::list() exactly -- load the parent,
 * pre-scope a UserLocationsModel query, hand it to the generic list service.
 *
 * Deliberately scoped to the primary role_id column only, not the `roles`
 * JSON extra-roles array getAllRoleIds() also considers -- no UI anywhere
 * assigns a user-location an extra role today, so there is nothing this
 * would ever surface that a whereJsonContains query wouldn't also miss
 * testing against. Revisit if/when extra-role assignment gets a UI.
 */
class RolesUserLocationsService
{
    public function list(string $uuid, array $params = []): array
    {
        $parent = RolesModel::where('uuid', $uuid)->firstOrFail();
        $query = UserLocationsModel::query()->where('role_id', $parent->id);
        $export = filter_var($params['export'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $format = $params['format'] ?? 'csv';

        return app(UserLocationsListService::class)->execute($params, $export, $format, $query);
    }
}
