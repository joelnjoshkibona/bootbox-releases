<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Menus\Services\MenusMineService;
use App\Platform\Support\Helpers;

/**
 * GET /roles/catalog: everything the role details page needs to draw its Permissions and Menus tabs:
 * the permissions an organization role may hold (name, label, module, and the menu leaf each one shows) and the
 * global menu tree. Organization roles don't hold Menus.list, so this endpoint serves both.
 */
class RolesCatalogService
{
    public function execute(): array
    {
        $permissions = PermissionsModel::query()->whereNotIn('module', MainRoles::platformOnlyModules())->orderBy('module')->orderBy('name')->get(['name', 'title', 'module']);
        $menus = $this->assignable(app(MenusMineService::class)->build([]));

        $menuOf = [];
        $walk = function (array $nodes) use (&$walk, &$menuOf) {
            foreach ($nodes as $node) {
                if ($node['children']) {
                    $walk($node['children']);
                } elseif ($node['permission']) {
                    $menuOf[$node['permission']] ??= ['title' => $node['title'], 'icon' => $node['icon']];
                }
            }
        };
        $walk($menus);

        return Helpers::success([
            'permissions' => $permissions->map(fn ($p) => array_filter([
                'name' => $p->name,
                'label' => $p->title,
                'module' => $p->module,
                'menu' => $menuOf[$p->name]['title'] ?? null,
                'menu_icon' => $menuOf[$p->name]['icon'] ?? null,
            ], fn ($v) => $v !== null))->values()->all(),
            'menus' => $menus,
        ], __('messages.retrieved', ['resource' => 'Role catalog']));
    }

    /** The tree without platform-only leaves (Menu Management) and without parents left empty by that. */
    private function assignable(array $nodes): array
    {
        $platform = PermissionsModel::query()->whereIn('module', MainRoles::platformOnlyModules())->pluck('name')->flip();
        $out = [];
        foreach ($nodes as $node) {
            if ($node['children']) {
                $node['children'] = $this->assignable($node['children']);
                if (! $node['children']) {
                    continue;
                }
            } elseif ($node['permission'] && isset($platform[$node['permission']])) {
                continue;
            }
            $out[] = $node;
        }

        return $out;
    }
}
