<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Unified delegation service for User Location Access page
 *
 * Returns all data needed for the unified location access management page
 * in a single response (no pagination):
 * - User's locations with roles/permissions JSON
 * - All available roles
 * - All available permissions
 */
class UsersLocationAccessDataService
{
    public function execute(array $params): array
    {
        try {
            $validParams = $this->validateParams($params);

            $user = UsersModel::where('uuid', $validParams['user_uuid'])->firstOrFail();

            // User's locations with relationships (unpaginated)
            // LocationsModel's relation method is camelCase (locationType()),
            // not the snake_case 'location_type' this previously used --
            // Eloquent's RelationNotFoundException on the wrong name meant
            // this endpoint 500'd for every caller.
            $userLocations = UserLocationsModel::where('user_id', $user->id)
                ->with(['location', 'location.locationType', 'location.status'])
                ->get();

            // All available roles (unpaginated)
            $roles = RolesModel::query()
                ->select(['id', 'name', 'description'])
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->get();

            // All available permissions (unpaginated)
            $permissions = PermissionsModel::query()
                ->select(['id', 'name', 'description', 'module'])
                ->orderBy('module')
                ->orderBy('name')
                ->get();

            return Helpers::success([
                'locations' => $userLocations->toArray(),
                'roles' => $roles->toArray(),
                'permissions' => $permissions->toArray(),
            ], __('messages.retrieved', ['resource' => 'Location access data']));
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
        } catch (\Exception $e) {
            return Helpers::error(__('messages.location_access_failed'), 500);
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
