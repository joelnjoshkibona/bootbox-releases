<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Delegation service for User Location Permissions page
 *
 * Returns all data needed in a single response (no pagination):
 * - User's locations with their granted/denied permissions JSON
 * - All available permissions for selection
 */
class UsersLocationPermissionsDataService
{
    public function execute(array $params): array
    {
        try {
            $validParams = $this->validateParams($params);

            $user = UsersModel::where('uuid', $validParams['user_uuid'])->firstOrFail();

            // Get all user locations with location + role relationships (unpaginated).
            // 'role' is eager-loaded so the frontend can both link to it (RelatedRecordLink
            // needs its uuid) and show whether a given permission is already granted via the
            // role itself (role.permissions) when rendering the grant/deny/default override UI.
            $userLocations = UserLocationsModel::where('user_id', $user->id)
                ->with(['location', 'location.locationType', 'location.status', 'role'])
                ->get();

            // Get all available permissions (unpaginated)
            $permissions = PermissionsModel::query()
                ->select(['id', 'name', 'description', 'module'])
                ->orderBy('module')
                ->orderBy('name')
                ->get();

            return Helpers::success([
                'locations' => $userLocations->toArray(),
                'permissions' => $permissions->toArray(),
            ], __('messages.retrieved', ['resource' => 'User location permissions data']));
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
        } catch (\Exception $e) {
            return Helpers::error(__('messages.location_permissions_failed'), 500);
        }
    }

    protected function validateParams(array $params): array
    {
        try {
            return validator($params, [
                'user_uuid' => ['required', 'string', 'exists:users,uuid'],
            ], [
                'user_uuid.required' => 'The user UUID is required.',
                'user_uuid.exists' => 'The specified user does not exist.',
            ])->validate();
        } catch (ValidationException $e) {
            throw new ApplicationException(__('messages.validation_failed'), $e->errors());
        }
    }
}
