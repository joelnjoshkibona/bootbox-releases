<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class RolesDeleteCheckService
{
    /**
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $params, ?Builder $query = null): array
    {
        try {
            if (empty($params['uuid'])) {
                throw new ApplicationException('UUID is required');
            }

            $record = ($query ?? RolesModel::query())->where('uuid', $params['uuid'])->first();

            if (! $record) {
                throw new ApplicationException('Record not found');
            }

            $relationships = $this->getActiveRelationships($record);
            $canDelete = empty($relationships);

            return Helpers::success([
                'record' => $record->toArray(),
                'relationships' => $relationships,
                'can_delete' => $canDelete,
            ], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function getActiveRelationships(RolesModel $record): array
    {
        $relationships = [];

        // System roles can never be deleted.
        if ($record->role_type === 'system') {
            $relationships[] = [
                'name' => 'is_system',
                'count' => 1,
                'label' => 'System Role',
                'message' => 'This is a system role and cannot be deleted.',
            ];
        }

        // user_locations.roles is a JSON array of EXTRA role ids (plain ints, as
        // UserLocationsManageRolesService writes and getAllRoleIds() reads) a user
        // holds at a location, beyond their primary user_locations.role_id — check
        // both, since either makes this role "in active use".
        $userLocationRolesCount = UserLocationsModel::whereJsonContains('roles', (int) $record->id)->count();
        if ($userLocationRolesCount > 0) {
            $relationships[] = [
                'name' => 'user_location_roles',
                'count' => $userLocationRolesCount,
                'label' => 'User Location Assignments',
                'message' => RolesInsights::make()->heldMessage($record),
            ];
        }

        // Note: permissions is intentionally NOT treated as a blocking
        // relationship here. RolesDeleteService (the actual delete handler)
        // only blocks on real user assignment (see beforeDelete()) — it
        // clears the permissions JSON column as part of the delete itself.
        // Flagging non-empty permissions as blocking here would make every
        // freshly created role (which is auto-assigned Dashboard permissions
        // in app(RolesCreateService::class)->afterCreate()) appear non-deletable in the
        // UI even though the delete endpoint would allow it.

        // Users directly assigned to this role via their primary
        // user_locations.role_id (RolesModel::users(), a hasManyThrough).
        $usersCount = $record->users()->count();
        if ($usersCount > 0) {
            $relationships[] = [
                'name' => 'users',
                'count' => $usersCount,
                'label' => 'Assigned Users',
                'message' => "{$usersCount} user(s) are assigned to this role. Remove users from this role first.",
            ];
        }

        return $relationships;
    }
}
