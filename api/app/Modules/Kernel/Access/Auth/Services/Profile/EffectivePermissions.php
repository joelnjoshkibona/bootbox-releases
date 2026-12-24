<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Access\Auth\Contracts\PreviewedAccess;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Auth;

/**
 * Thin wrapper over EffectivePermissionService for the profile and the menus: the signed-in
 * request's permission names in the current organization, optionally at one location. While
 * "view as" is open, `current()` answers for the viewed user or role.
 */
class EffectivePermissions
{
    /** The signed-in request's permission names, as the viewed user or role while View as is open. */
    public static function current(?int $locationId = null): array
    {
        $context = app(PreviewedAccess::class);
        if ($context->isRole()) {
            return $context->permissionNames();
        }

        return self::for(Auth::user(), $locationId)['permissions'];
    }

    /**
     * @return array{permissions: string[], role: array{id: int, name: string}|null}
     */
    public static function for(UsersModel $user, ?int $locationId = null): array
    {
        $organizationId = CurrentOrganization::instance()->id();
        $permissions = EffectivePermissionService::instance()->forRequest($user, $locationId, $organizationId);

        $role = null;
        $mainRoleId = $organizationId ? Organizations::mainRoleId($user, $organizationId) : null;
        if ($mainRoleId && ($locationId === null || $permissions !== [])) {
            $main = RolesModel::withoutGlobalScopes()->find($mainRoleId);
            $role = $main ? ['id' => $main->id, 'name' => $main->name] : null;
        }

        return ['permissions' => $permissions, 'role' => $role];
    }
}
