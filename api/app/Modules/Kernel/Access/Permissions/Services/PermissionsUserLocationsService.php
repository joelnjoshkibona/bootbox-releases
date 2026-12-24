<?php

namespace App\Modules\Kernel\Access\Permissions\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsListService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;

/**
 * Delegation: which user-locations effectively have this permission. Mirrors
 * the real cascade every permission:X route check runs
 * (EffectivePermissionService): denied_permissions always
 * wins, else granted_permissions wins, else the row's own role must have it.
 *
 * Scoped to the primary role_id column only, not the `roles` extra-roles
 * JSON array -- same deliberate limitation as RolesUserLocationsService,
 * for the same reason (no UI assigns an extra role today).
 */
class PermissionsUserLocationsService
{
    public function list(string $uuid, array $params = []): array
    {
        $parent = PermissionsModel::where('uuid', $uuid)->firstOrFail();

        $roleIdsWithPermission = RolesModel::whereJsonContains('permissions', $parent->name)->pluck('id')->all();

        $query = UserLocationsModel::query()
            ->where(function ($q) use ($parent, $roleIdsWithPermission) {
                $q->whereJsonContains('granted_permissions', $parent->name)
                    ->orWhereIn('role_id', $roleIdsWithPermission);
            })
            // whereJsonDoesntContain() alone would wrongly exclude every row that has
            // never had a deny override at all: MySQL's JSON_CONTAINS(NULL, ...) is
            // NULL, and NOT NULL is still NULL, which SQL's three-valued WHERE logic
            // treats as "does not match" -- the opposite of what a null denied_permissions
            // column actually means (no denial exists). Confirmed live: without this,
            // the query returned zero rows even for a permission the user's role plainly
            // grants. whereNull() covers that case explicitly.
            ->where(function ($q) use ($parent) {
                $q->whereNull('denied_permissions')->orWhereJsonDoesntContain('denied_permissions', $parent->name);
            });

        $export = filter_var($params['export'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $format = $params['format'] ?? 'csv';

        return app(UserLocationsListService::class)->execute($params, $export, $format, $query);
    }
}
