<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Delegation service for User Location Roles page
 *
 * Returns all data needed in a single response (no pagination):
 * - User's locations with their roles JSON
 * - All available roles for selection
 */
class UsersLocationRolesDataService
{
    public function execute(array $params): array
    {
        try {
            $validParams = $this->validateParams($params);

            $user = UsersModel::where('uuid', $validParams['user_uuid'])->firstOrFail();

            // Get all user locations with location relationship (unpaginated)
            $userLocations = UserLocationsModel::where('user_id', $user->id)
                ->with(['location', 'location.location_type', 'location.status'])
                ->get();

            // Get all available roles (unpaginated)
            $roles = RolesModel::query()
                ->select(['id', 'name', 'description'])
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->get();

            return Helpers::success([
                'locations' => $userLocations->toArray(),
                'roles' => $roles->toArray(),
            ], __('messages.retrieved', ['resource' => 'User location roles data']));
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
        } catch (\Exception $e) {
            return Helpers::error(__('messages.location_roles_failed'), 500);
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
