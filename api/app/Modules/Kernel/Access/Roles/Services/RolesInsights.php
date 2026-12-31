<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * The numbers the Roles list and details show: permissions held, menus visible, who holds a role,
 * and the KPI tiles. Everything is read for the current organization (UserLocationsModel is scoped);
 * the menu tree is global.
 */
class RolesInsights
{
    /** @var array<int, array<int, true>>|null role id => [user id => true] */
    private ?array $holders = null;

    /** @var array<int, array<int, int[]>> role id => user id => location ids (custom roles) */
    private array $custom = [];

    private ?array $menuTree = null;

    private ?int $permsTotal = null;

    /** @var array<int, string>|null user id => name of every holder in the organization */
    private ?array $names = null;

    public static function make(): self
    {
        return new self;
    }

    /** Permissions an organization role may hold (the platform-only modules are left out: they are the developer's). */
    public function permissionsTotal(): int
    {
        return $this->permsTotal ??= PermissionsModel::query()->whereNotIn('module', MainRoles::platformOnlyModules())->count();
    }

    /** @return array<int, array{leaves: array<int, string[]>}> top-level menus with the permission names of each leaf (any one of them shows it) */
    private function menus(): array
    {
        if ($this->menuTree !== null) {
            return $this->menuTree;
        }
        $rows = MenusModel::query()->where('is_active', true)->orderBy('position')->get();
        $byParent = $rows->groupBy('parent_id');
        $leavesOf = function (MenusModel $row) use (&$leavesOf, $byParent): array {
            $children = $byParent->get($row->id, collect());
            if ($children->isEmpty()) {
                return $row->display_mode !== null ? [] : [array_values(array_filter((array) $row->permission))];
            }

            return $children->flatMap(fn (MenusModel $c) => $leavesOf($c))->all();
        };
        $top = $byParent->get(null, collect())->map(fn (MenusModel $row) => ['leaves' => $leavesOf($row)])->all();

        // A menu nobody in an organization can ever see (Menu Management) is not counted.
        $assignable = array_flip(MainRoles::permissionNames('*'));

        return $this->menuTree = array_values(array_filter($top, fn ($m) => $this->shows($m, $assignable)));
    }

    /** A menu shows when any of its leaves does; a leaf with no permission is open to everyone. */
    private function shows(array $menu, array $held): bool
    {
        foreach ($menu['leaves'] as $needs) {
            if ($needs === [] || array_filter($needs, fn ($p) => isset($held[$p]))) {
                return true;
            }
        }

        return false;
    }

    public function menusTotal(): int
    {
        return count($this->menus());
    }

    /** @param  string[]  $permissions */
    public function menusVisible(array $permissions): int
    {
        $held = array_flip($permissions);

        return count(array_filter($this->menus(), fn ($m) => $this->shows($m, $held)));
    }

    private function load(): void
    {
        if ($this->holders !== null) {
            return;
        }
        $this->holders = [];
        $rows = UserLocationsModel::query()->get(['user_id', 'location_id', 'role_id', 'roles', 'is_primary']);
        foreach ($rows as $row) {
            if ($row->is_primary && $row->role_id) {
                $this->holders[(int) $row->role_id][(int) $row->user_id] = true;
            }
            foreach ((array) $row->roles as $id) {
                $this->holders[(int) $id][(int) $row->user_id] = true;
                $this->custom[(int) $id][(int) $row->user_id][] = (int) $row->location_id;
            }
        }
    }

    public function holdersCount(RolesModel $role): int
    {
        $this->load();

        return count($this->holders[$role->id] ?? []);
    }

    /** @return int[] user ids holding the role in this organization */
    public function holderIds(RolesModel $role): array
    {
        $this->load();

        return array_keys($this->holders[$role->id] ?? []);
    }

    /** @return int[] location ids where $userId holds the custom role $role */
    public function locationIds(RolesModel $role, int $userId): array
    {
        $this->load();

        return array_values(array_unique($this->custom[$role->id][$userId] ?? []));
    }

    /** @return string[] names of the first holders (the AvatarStack of the list), oldest holder first */
    public function holderNames(RolesModel $role, int $limit = 3): array
    {
        $names = $this->names ??= UsersModel::query()->whereIn('id', array_keys(array_replace(...array_values($this->loaded() ?: [[]]))))->orderBy('id')->pluck('name', 'id')->all();

        return array_slice(array_values(array_intersect_key($names, array_flip($this->holderIds($role)))), 0, $limit);
    }

    /** @return array<int, array<int, true>> */
    private function loaded(): array
    {
        $this->load();

        return $this->holders ?? [];
    }

    /** "3 users hold it at 2 locations" (the delete block's reason). */
    public function heldMessage(RolesModel $role): string
    {
        $users = $this->holdersCount($role);
        $places = count(array_unique(array_merge(...array_map(fn ($id) => $this->locationIds($role, $id), $this->holderIds($role)))));

        return __(match (true) {
            $users === 1 && $places === 1 => ':users user holds it at :places location.',
            $users === 1 => ':users user holds it at :places locations.',
            $places === 1 => ':users users hold it at :places location.',
            default => ':users users hold it at :places locations.',
        }, ['users' => $users, 'places' => $places]);
    }

    /** Roles an organization sees: the platform's developer role is never listed. */
    public static function visible()
    {
        return RolesModel::query()->whereRaw('LOWER(name) <> ?', ['developer']);
    }

    /** @return array<string, mixed> the numbers one row of the list / the details header adds */
    public function counts(RolesModel $role): array
    {
        $permissions = array_values(array_unique((array) $role->permissions));

        return [
            'perms_count' => count($permissions),
            'perms_total' => $this->permissionsTotal(),
            'holders_count' => $this->holdersCount($role),
            'menus_visible' => $this->menusVisible($permissions),
            'menus_total' => $this->menusTotal(),
            'locked' => $role->isOwner(),
            'is_main' => $role->role_type === 'system',
            // a main role's key (the platform's or a product's), for View as and the pickers
            'main_key' => $role->role_type === 'system' ? RolesModel::keyFor((string) $role->name) : null,
        ];
    }

    /** @return array<string, int> */
    public function kpis(): array
    {
        $this->load();
        $roles = self::visible()->get(['id', 'role_type']);
        $main = $roles->where('role_type', 'system')->count();

        $users = UserLocationsModel::query()->where('is_primary', true)->whereNotNull('role_id')->distinct()->pluck('user_id')
            ->reject(fn ($id) => (string) $id === (string) UsersModel::DEVELOPER);
        $withCustom = [];
        foreach ($roles->where('role_type', 'custom') as $role) {
            foreach ($this->holders[$role->id] ?? [] as $userId => $_) {
                $withCustom[$userId] = true;
            }
        }
        $direct = UserLocationsModel::query()->where('is_primary', true)->get(['user_id', 'granted_permissions'])
            ->filter(fn ($row) => ! empty($row->granted_permissions))->pluck('user_id')->unique()->count();

        return [
            'roles' => $roles->count(),
            'main' => $main,
            'custom' => $roles->count() - $main,
            'users' => $users->count(),
            'with_custom_role' => count($withCustom),
            'direct_grants' => $direct,
        ];
    }
}
