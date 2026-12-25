<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Access\Auth\Services\Profile\EffectivePermissions;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Content\Menus\Support\MenuWords;
use App\Platform\Modules\ModuleRegistry;

/**
 * GET /menus/mine: the active menu tree shaped as the web MenuNode, with
 * `visible` computed for the signed-in user's effective permissions in the current organization
 * (at X-Location-Id when sent; as the viewed user or role while View as is open).
 *
 * A leaf is visible when it needs no permission (the Dashboard) or the user holds it. A parent is
 * visible when ANY child is. Hidden leaves are still returned, with visible=false: the No access
 * page needs their title and permission. Inactive menus are not returned at all.
 */
class MenusMineService
{
    public function execute(array $data = []): array
    {
        $locationId = request()->header('X-Location-Id');

        return $this->build(EffectivePermissions::current($locationId ? (int) $locationId : null));
    }

    /**
     * @param  string[]  $permissions  the permission names the tree is evaluated for
     */
    public function build(array $permissions, bool $onlyActive = true): array
    {
        // A switched-off module's links stay in the table and are left out of the tree.
        $rows = MenusModel::query()->when($onlyActive, fn ($q) => $q->where('is_active', true))->orderBy('position')->orderBy('id')->get()
            ->reject(fn (MenusModel $row) => $this->moduleIsOff($row))
            ->groupBy('parent_id');

        $titles = PermissionsModel::query()
            ->whereIn('name', $rows->flatten(1)->flatMap(fn (MenusModel $row) => $this->requiredPermissions($row))->unique()->all())
            ->pluck('title', 'name');

        return $this->tree($rows, null, array_flip($permissions), $titles->all());
    }

    private function tree($rows, ?int $parentId, array $held, array $titles): array
    {
        return $rows->get($parentId, collect())->map(function (MenusModel $row) use ($rows, $held, $titles) {
            $children = $this->tree($rows, $row->id, $held, $titles);
            $isParent = $children !== [] || $row->display_mode !== null;
            $required = $this->requiredPermissions($row);

            $visible = $isParent
                ? collect($children)->contains('visible', true)
                : ($required === [] || collect($required)->contains(fn ($permission) => isset($held[$permission])));

            return [
                'id' => $row->uuid,
                'title' => MenuWords::of($row->title),
                'icon' => $row->icon,
                'route' => $isParent ? null : $row->url,
                'mode' => $isParent ? ($row->display_mode ?? 'dropdown') : null,
                'animation' => $isParent ? $row->animation : null,
                'group_label' => MenuWords::of($row->group_label),
                'permission' => $isParent ? null : ($required[0] ?? null),
                'permission_title' => $isParent || $required === [] ? null : ($titles[$required[0]] ?? null),
                'visible' => $visible,
                'children' => $children,
            ];
        })->values()->all();
    }

    /** A row a module brought (module_route "module:{Key}:…") whose module is switched off. */
    private function moduleIsOff(MenusModel $row): bool
    {
        if (! str_starts_with((string) $row->module_route, 'module:')) {
            return false;
        }

        return ! ModuleRegistry::isEnabled(explode(':', (string) $row->module_route)[1]);
    }

    /** @return string[] the permission names a menu row needs (any one of them), none for an open row */
    private function requiredPermissions(MenusModel $row): array
    {
        return array_values(array_filter((array) $row->permission));
    }
}
