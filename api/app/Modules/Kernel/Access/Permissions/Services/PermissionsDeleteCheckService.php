<?php

namespace App\Modules\Kernel\Access\Permissions\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

/**
 * Service for checking if a permission can be deleted.
 *
 * Returns the permission record along with any active relationships
 * that would prevent deletion. Used by the frontend delete page
 * to show the user what dependencies exist.
 */
class PermissionsDeleteCheckService
{
    /**
     * Check if a permission can be deleted and return relationship info.
     *
     * @param  array  $params  Parameters including 'uuid'
     * @return array Response with permission data and relationship info
     */
    public function execute(array $params): array
    {
        try {
            if (empty($params['uuid'])) {
                throw new ApplicationException(__('messages.uuid_required'));
            }

            $permission = PermissionsModel::where('uuid', $params['uuid'])
                ->with(['creator', 'updater'])
                ->first();

            if (! $permission) {
                throw new ApplicationException(__('messages.not_found', ['resource' => 'Permission']));
            }

            $relationships = $this->getActiveRelationships($permission);
            $canDelete = empty($relationships);

            return Helpers::success([
                'permission' => $permission->toArray(),
                'relationships' => $relationships,
                'can_delete' => $canDelete,
            ], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    /**
     * Get all active relationships that prevent deletion.
     *
     * @return array Array of relationship info
     */
    protected function getActiveRelationships(PermissionsModel $permission): array
    {
        $relationships = [];

        // Check roles that have this permission in their permissions JSON column
        $rolePermissionsCount = RolesModel::withoutGlobalScope(OrganizationScope::class)->whereJsonContains('permissions', $permission->name)->count();
        if ($rolePermissionsCount > 0) {
            $relationships[] = [
                'name' => 'role_permissions',
                'count' => $rolePermissionsCount,
                'label' => 'Role Assignments',
                'message' => __('messages.has_role_permissions', ['count' => $rolePermissionsCount]),
            ];
        }

        // Check user_locations that have this permission in granted_permissions or denied_permissions JSON columns
        $userLocationPermissionsCount = UserLocationsModel::whereJsonContains('granted_permissions', $permission->name)
            ->orWhereJsonContains('denied_permissions', $permission->name)
            ->count();
        if ($userLocationPermissionsCount > 0) {
            $relationships[] = [
                'name' => 'user_location_permissions',
                'count' => $userLocationPermissionsCount,
                'label' => 'User Permission Assignments',
                'message' => __('messages.has_direct_permissions', ['count' => $userLocationPermissionsCount]),
            ];
        }

        return $relationships;
    }
}
