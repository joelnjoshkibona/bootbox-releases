<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Rules\PlatformOnlyPermission;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * PUT /roles/{uuid}/permissions: the full permission set of a role in one write, so the activity log gets
 * ONE entry (before and after) and the permission cache is bumped once; it applies on the holders' next request.
 * The Owner role is locked. A shared main role is copied to the organization on its first save.
 */
class RolesUpdatePermissionsService
{
    public function execute(array $data, array $params): array
    {
        try {
            $role = RolesModel::where('uuid', $params['uuid'] ?? '')->firstOrFail();
        } catch (ModelNotFoundException) {
            return Helpers::error(__('messages.not_found', ['resource' => 'Role']), 404);
        }
        if ($role->isOwner()) {
            return Helpers::error('The Owner role always has every permission and cannot be edited.', 403);
        }

        try {
            $valid = validator($data, [
                'permissions' => ['present', 'array'],
                'permissions.*' => ['string', 'distinct', 'exists:permissions,name', new PlatformOnlyPermission],
            ])->validate();
        } catch (ValidationException $e) {
            return Helpers::error(__('messages.validation_failed'), 422, $e->errors());
        }

        // a role's permissions are part of the role: changing them is changing it
        if (($held = ActionGate::holdsSave($this, ['permissions' => array_values(array_unique($valid['permissions']))], ['uuid' => $role->uuid], $role, as: ['Roles', 'edit'])) !== null) {
            return $held;
        }

        $before = array_values(array_unique((array) $role->permissions));
        $after = array_values(array_unique($valid['permissions']));

        // A shared main role is copied to this organization on its first save (see MainRoles::saveSet).
        $saved = MainRoles::saveSet($role, $after, auth()->id());
        app(EffectivePermissionService::class)->bump();

        $insights = RolesInsights::make();
        $fresh = $saved->fresh();

        return Helpers::success($fresh->toArray() + $insights->counts($fresh) + [
            'added' => array_values(array_diff($after, $before)),
            'removed' => array_values(array_diff($before, $after)),
        ], __('messages.permissions_updated'));
    }
}
