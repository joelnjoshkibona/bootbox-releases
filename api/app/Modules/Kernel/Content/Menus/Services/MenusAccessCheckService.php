<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Validation\ValidationException;

/**
 * GET /menus/access-check?role_uuid= | user_uuid=: the Menu Management simulator. Answers which
 * menus a role (its permissions, as in a role preview) or a user (their effective permissions across
 * the current organization) would see, by the same OR rule as the sidebar. A hidden menu
 * (is_active = false) is never seen by anyone.
 */
class MenusAccessCheckService
{
    /**
     * @return array{subject: array<string, mixed>, permissions: string[], menus: list<array{uuid: string, visible: bool}>, summary: array{visible_top: int, total_top: int}}
     */
    public function execute(array $query): array
    {
        $roleUuid = $query['role_uuid'] ?? null;
        $userUuid = $query['user_uuid'] ?? null;
        if (($roleUuid === null) === ($userUuid === null)) {
            throw ValidationException::withMessages(['role_uuid' => [__('Give either role_uuid or user_uuid.')]]);
        }

        [$permissions, $subject] = $roleUuid !== null ? $this->forRole((string) $roleUuid) : $this->forUser((string) $userUuid);

        $active = MenusModel::query()->pluck('is_active', 'uuid')->all();
        $menus = [];
        $top = 0;
        $visibleTop = 0;
        foreach (app(MenusMineService::class)->build($permissions, false) as $node) {
            $parentOn = (bool) ($active[$node['id']] ?? false);
            $seen = $parentOn && $node['visible'];
            $menus[] = ['uuid' => $node['id'], 'visible' => $seen];
            foreach ($node['children'] as $child) {
                $menus[] = ['uuid' => $child['id'], 'visible' => $parentOn && ($active[$child['id']] ?? false) && $child['visible']];
            }
            $top++;
            $visibleTop += $seen ? 1 : 0;
        }

        return ['subject' => $subject, 'permissions' => array_values($permissions), 'menus' => $menus, 'summary' => ['visible_top' => $visibleTop, 'total_top' => $top]];
    }

    /** @return array{0: string[], 1: array<string, mixed>} */
    private function forRole(string $uuid): array
    {
        $role = RolesModel::query()->where('uuid', $uuid)->firstOrFail(); // scoped to this organization, plus the shared main roles
        $service = EffectivePermissionService::instance();
        $permissions = $role->role_type === 'system'
            ? $service->forRolePreview(RolesModel::keyFor($role->name))
            : array_values(array_filter((array) $role->permissions, 'is_string'));

        return [$permissions, ['kind' => 'role', 'uuid' => $role->uuid, 'name' => $role->name]];
    }

    /** @return array{0: string[], 1: array<string, mixed>} */
    private function forUser(string $uuid): array
    {
        $organizationId = (int) CurrentOrganization::instance()->id();
        $user = UsersModel::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless(Organizations::isMember($user, $organizationId), 404);

        $mainRoleId = Organizations::mainRoleId($user, $organizationId);
        $main = $mainRoleId ? RolesModel::withoutGlobalScopes()->find($mainRoleId) : null;

        return [
            EffectivePermissionService::instance()->orgWide($user, $organizationId),
            ['kind' => 'user', 'uuid' => $user->uuid, 'name' => $user->name, 'role' => $main ? ['uuid' => $main->uuid, 'name' => $main->name] : null],
        ];
    }
}
