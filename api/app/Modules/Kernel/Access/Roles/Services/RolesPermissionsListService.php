<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Service for listing role permissions (delegation endpoint)
 *
 * Returns the role's assigned permission names (from JSON column) and
 * all available permissions (unpaginated) in a single response.
 * Read-only operation — no transactions needed.
 */
class RolesPermissionsListService
{
    /**
     * Execute permission list operation
     *
     * @param  array  $params  Operation parameters containing:
     *                         - uuid: string (role UUID, required)
     * @return array Success response with:
     *               - existing_permissions: string[] (assigned permission names from roles.permissions JSON)
     *               - permissions: array[] (all available permissions, unpaginated)
     */
    public function execute(array $params): array
    {
        try {
            $validParams = $this->validateParams($params);

            $role = RolesModel::where('uuid', $validParams['uuid'])->firstOrFail();

            return $this->process($role);
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            return Helpers::error(__('messages.not_found', ['resource' => 'Role']), 404);
        } catch (\Exception $e) {
            return Helpers::error(__('messages.role_permissions_failed'), 500);
        }
    }

    protected function validateParams(array $params): array
    {
        try {
            return validator(
                $params,
                [
                    'uuid' => ['required', 'string', 'exists_in_org:roles,uuid'],
                ],
                [
                    'uuid.required' => 'The UUID field is required.',
                    'uuid.string' => 'The UUID must be a string.',
                    'uuid.exists' => 'The specified role does not exist.',
                ]
            )->validate();
        } catch (ValidationException $e) {
            throw new ApplicationException(__('messages.validation_failed'), $e->errors());
        }
    }

    /**
     * Return assigned permission names from JSON column + all available permissions.
     */
    private function process(RolesModel $role): array
    {
        // Read assigned permission names from roles.permissions JSON column
        $existingPermissions = $role->permissions ?? [];

        // Get all available permissions (unpaginated)
        $allPermissions = PermissionsModel::query()
            ->select(['id', 'name', 'description', 'module'])
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->toArray();

        return Helpers::success([
            'existing_permissions' => $existingPermissions,
            'permissions' => $allPermissions,
        ], __('messages.retrieved', ['resource' => 'Role permissions']));
    }
}
