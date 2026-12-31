<?php

namespace App\Modules\Core\Access\ViewAs;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;

/** The synthetic user of a role preview: a main role plus an optional custom role, their permissions unioned. */
class ViewAsRoles
{
    public const PREVIEWABLE = [RolesModel::ADMIN, RolesModel::EDITOR, RolesModel::VIEWER];

    /** The main roles a role preview may start from: the platform's (not Owner, nor one the product leaves out) and every product main role. */
    public static function previewable(): array
    {
        return array_values(array_intersect(array_merge(self::PREVIEWABLE, MainRoles::productKeys()), MainRoles::offered()));
    }

    /** @return string[] permission names */
    public static function permissionNames(string $mainRole, ?int $customRoleId = null, ?int $locationId = null): array
    {
        return EffectivePermissionService::instance()->forRolePreview($mainRole, $customRoleId, $locationId);
    }
}
