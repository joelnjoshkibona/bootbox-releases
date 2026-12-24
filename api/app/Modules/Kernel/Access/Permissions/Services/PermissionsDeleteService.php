<?php

namespace App\Modules\Kernel\Access\Permissions\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Service for deleting permission records.
 *
 * Handles validation of deletion constraints and database removal
 * with transaction support.
 */
class PermissionsDeleteService
{
    /**
     * Execute the permission deletion workflow.
     *
     * @param  array  $data  Request data (not used for delete)
     * @param  array  $params  Parameters including 'uuid'
     * @return array Response with success/error status
     */
    public function execute(array $data = [], array $params = []): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);

            $permission = PermissionsModel::query()
                ->where('uuid', $validParams['uuid'])
                ->first();

            if (! $permission) {
                DB::rollBack();

                return Helpers::error(__('messages.not_found', ['resource' => 'Permission']), 404);
            }

            $this->beforeDelete($permission);
            $permission->delete();

            DB::commit();

            return Helpers::success([], __('messages.deleted', ['resource' => 'Permission']));
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 500);
        }
    }

    /**
     * Validate route parameters.
     *
     * @param  array  $params  Route parameters
     * @return array Validated parameters
     *
     * @throws ApplicationException If validation fails
     */
    protected function validateParams(array $params): array
    {
        $rules = [
            'uuid' => 'required|string|exists:'.PermissionsModel::TABLE.',uuid',
        ];

        $messages = [
            'uuid.required' => 'Permission UUID is required.',
            'uuid.string' => 'Invalid UUID format.',
            'uuid.exists' => 'Permission not found.',
        ];

        $validator = Validator::make($params, $rules, $messages);
        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    /**
     * Pre-deletion validation and constraint checks.
     *
     * @param  PermissionsModel  $permission  The permission to be deleted
     *
     * @throws ApplicationException If deletion constraints are violated
     */
    protected function beforeDelete(PermissionsModel $permission): void
    {
        // Rule 1: Check roles that have this permission in their permissions JSON column
        $rolePermissionsCount = RolesModel::withoutGlobalScope(OrganizationScope::class)->whereJsonContains('permissions', $permission->name)->count();
        if ($rolePermissionsCount > 0) {
            throw new ApplicationException(
                "Cannot delete permission. {$rolePermissionsCount} role(s) have this permission assigned. ".
                'Remove the permission from these roles first.'
            );
        }

        // Rule 2: Check user_locations that have this permission in granted_permissions or denied_permissions JSON columns
        $userLocationPermissionsCount = UserLocationsModel::whereJsonContains('granted_permissions', $permission->name)
            ->orWhereJsonContains('denied_permissions', $permission->name)
            ->count();
        if ($userLocationPermissionsCount > 0) {
            throw new ApplicationException(
                "Cannot delete permission. {$userLocationPermissionsCount} user-location(s) have this permission directly assigned. ".
                'Remove these assignments first.'
            );
        }
    }
}
