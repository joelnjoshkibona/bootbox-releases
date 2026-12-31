<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Auth\Permissions\PermissionNameRules;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\LocationClosures\LocationClosuresModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\Services\UserRemovalService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Users at a location: who is assigned here, who is inherited from
 * above, and the assignment edits behind the Assign sheet. Roles here are custom roles only (the main
 * role is the organization's, on the user's primary row); grants and denies are permission names.
 */
class LocationsUsersService
{
    /**
     * GET /locations/{uuid}/users?inherited=1 (the two groups), or with filters / params the list contract of a
     * scoped list: one page of users here and from above, with counts and the filter fields.
     */
    public function list(string $uuid, array $query): array
    {
        $location = $this->location($uuid);
        if (isset($query['filters']) || isset($query['params'])) {
            return $this->page($location, $query);
        }
        $direct = $this->directRows($location);
        $mainRoles = $this->mainRoles($direct->pluck('user_id')->all());
        $roleNames = $this->roleNames();

        $rows = $direct->map(fn (UserLocationsModel $ul) => $this->present($ul, $mainRoles, $roleNames))->values();
        $inherited = filter_var($query['inherited'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? $this->inheritedRows($location, $direct->pluck('user_id')->all(), $roleNames)
            : [];

        return Helpers::success([
            'data' => $rows->all(),
            'inherited' => $inherited,
            'meta' => ['direct' => $rows->count(), 'inherited' => count($inherited)],
            'roles' => $this->customRoles(),
        ], 'Records fetched successfully');
    }

    /**
     * The Users tab's scoped list. filters: `from` (here | above), `main_role` (owner, admin, editor, viewer),
     * `overrides` (granted | denied | none), each `in` / `eq` (or `nin` / `neq`), and `search` (contains: name, email,
     * main role and the custom roles here). params: page, per_page (up to 100), sort (name | since) and order.
     * `counts` ignore the filters so the quick tabs keep their numbers; everything stays inside the location's reach.
     */
    private function page(LocationsModel $location, array $query): array
    {
        $valid = validator($query, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer', 'min:1'],
            'params.per_page' => ['nullable', 'integer', 'min:1'],
            'params.sort' => ['nullable', 'string', 'in:name,since'],
            'params.order' => ['nullable', 'string', 'in:asc,desc'],
        ])->validate();
        $filters = $valid['filters'] ?? [];
        $params = $valid['params'] ?? [];

        $direct = $this->directRows($location);
        $roleNames = $this->roleNames();
        $mainRoles = $this->mainRoles($direct->pluck('user_id')->all());
        $here = $direct->map(fn (UserLocationsModel $ul) => $this->present($ul, $mainRoles, $roleNames) + ['assigned' => 'here'])->values()->all();
        $above = array_map(fn (array $row) => $row + ['assigned' => 'above'], $this->inheritedRows($location, $direct->pluck('user_id')->all(), $roleNames));
        $all = collect(array_merge($here, $above));

        $rows = $all->filter(function (array $row) use ($filters) {
            foreach (['from' => $row['assigned'], 'main_role' => $row['main_role']['key'] ?? '', 'overrides' => $row['denied'] ? 'denied' : ($row['granted'] ? 'granted' : 'none')] as $key => $value) {
                if (isset($filters[$key]) && ! $this->filterAccepts($filters[$key], (string) $value)) {
                    return false;
                }
            }
            $needle = mb_strtolower(trim((string) ($filters['search']['value'] ?? '')));

            return $needle === '' || str_contains(mb_strtolower($row['user']['name'].' '.$row['user']['email'].' '.($row['main_role']['name'] ?? '').' '.implode(' ', array_column($row['roles_here'], 'name'))), $needle);
        });

        $sort = $params['sort'] ?? 'name';
        $rows = $rows->sortBy(fn (array $row) => [$sort === 'since' ? (string) $row['since'] : mb_strtolower($row['user']['name']), mb_strtolower($row['user']['name'])], SORT_REGULAR, ($params['order'] ?? 'asc') === 'desc')->values();

        $perPage = min(100, max(1, (int) ($params['per_page'] ?? 20)));
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $current = min(max(1, (int) ($params['page'] ?? 1)), $lastPage);
        $slice = $rows->slice(($current - 1) * $perPage, $perPage)->values();

        return Helpers::success([
            'data' => $slice->all(),
            'meta' => ['current_page' => $current, 'from' => $total ? ($current - 1) * $perPage + 1 : null, 'last_page' => $lastPage, 'per_page' => $perPage, 'to' => $total ? ($current - 1) * $perPage + $slice->count() : null, 'total' => $total],
            'counts' => ['all' => $all->count(), 'here' => count($here), 'above' => count($above)],
            'filterFields' => $this->usersFilterFields(),
            'roles' => $this->customRoles(),
            'here_user_ids' => $direct->pluck('user_id')->values()->all(),
        ], 'Records fetched successfully');
    }

    /** One filter of the users list: `in` / `eq` keep the listed values, `nin` / `neq` drop them. */
    private function filterAccepts(array $filter, string $value): bool
    {
        $values = array_map('strval', (array) ($filter['value'] ?? []));
        $listed = in_array($value, $values, true);

        return in_array($filter['operator'] ?? 'in', ['nin', 'neq'], true) ? ! $listed : $listed;
    }

    /** @return array<int, array<string, mixed>> */
    private function usersFilterFields(): array
    {
        $main = RolesModel::query()->where('role_type', '!=', 'custom')->orderBy('id')->pluck('name')->map(fn ($name) => ['id' => strtolower($name), 'name' => $name])->values();

        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'from', 'label' => 'Assigned', 'type' => 'select', 'options' => [['id' => 'here', 'name' => 'Here'], ['id' => 'above', 'name' => 'At a location above']]],
            ['key' => 'main_role', 'label' => 'Main role', 'type' => 'select', 'options' => $main],
            ['key' => 'overrides', 'label' => 'Overrides', 'type' => 'select', 'options' => [['id' => 'granted', 'name' => 'Has granted permissions'], ['id' => 'denied', 'name' => 'Has denied permissions'], ['id' => 'none', 'name' => 'No overrides']]],
        ];
    }

    /** POST /locations/{uuid}/assignments */
    public function assign(string $uuid, array $data): array
    {
        $location = $this->location($uuid);
        $valid = validator($data, [
            'user_uuid' => ['required_without:user_id', 'nullable', 'string', 'exists:users,uuid'],
            'user_id' => ['required_without:user_uuid', 'nullable', 'integer', 'exists:users,id'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'distinct'],
            'is_primary' => ['nullable', 'boolean'],
        ])->validate();

        $user = $this->userFrom($valid);
        $organizationId = (int) CurrentOrganization::instance()->id();
        $orgRows = $this->orgRows((int) $user->id);
        if ($orgRows->isEmpty() || in_array((int) $user->id, [(int) UsersModel::DEVELOPER, (int) UsersModel::SYSTEM], true)) {
            throw ValidationException::withMessages(['user_uuid' => [__("This user doesn't belong to the organization. Invite them first.")]]);
        }
        if ($orgRows->contains('location_id', $location->id)) {
            throw ValidationException::withMessages(['user_uuid' => [__('This user is already assigned here.')]]);
        }
        $roleIds = $this->resolveRoles($valid['roles'] ?? []);

        $row = DB::transaction(function () use ($user, $location, $roleIds, $valid, $orgRows, $organizationId) {
            $main = $orgRows->firstWhere('is_primary', true) ?? $orgRows->first();
            $makePrimary = (bool) ($valid['is_primary'] ?? false);
            if ($makePrimary) {
                $this->clearPrimary((int) $user->id, $organizationId);
            }

            return UserLocationsModel::create([
                'user_id' => $user->id,
                'location_id' => $location->id,
                'role_id' => $main->role_id,
                'is_primary' => $makePrimary,
                'roles' => $roleIds,
                'granted_permissions' => [],
                'denied_permissions' => [],
                'created_by_id' => Auth::id(),
            ]);
        });
        app(EffectivePermissionService::class)->bump();

        $row = $row->fresh(['user']);

        return Helpers::success($this->present($row, $this->mainRoles([$row->user_id]), $this->roleNames()), 'User assigned', 201);
    }

    /** PUT /user-locations/{uuid} (Users.manageRoles; grants and denies also need Users.managePermissions) */
    public function update(string $uuid, array $data): array
    {
        $row = $this->assignment($uuid);
        $valid = validator($data, [
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'distinct'],
            'is_primary' => ['nullable', 'boolean'],
            ...PermissionNameRules::grantsAndDenies(),
        ])->after(fn ($v) => PermissionNameRules::rejectGrantedAndDenied($v, $this->mergedOverrides($row, $data)))->validate();

        $touchesPermissions = array_key_exists('granted_permissions', $valid) || array_key_exists('denied_permissions', $valid);
        if ($touchesPermissions && ! Gate::allows('permission', ['Users.managePermissions'])) {
            abort(403, __('You do not have the required permission: :permission', ['permission' => 'Users.managePermissions']));
        }

        $changes = ['updated_by_id' => Auth::id()];
        if (array_key_exists('roles', $valid)) {
            $changes['roles'] = $this->resolveRoles($valid['roles'] ?? []);
        }
        foreach (['granted_permissions', 'denied_permissions'] as $key) {
            if (array_key_exists($key, $valid)) {
                $changes[$key] = array_values(array_unique($valid[$key] ?? []));
            }
        }

        DB::transaction(function () use ($row, $valid, $changes) {
            $makePrimary = array_key_exists('is_primary', $valid) ? (bool) $valid['is_primary'] : null;
            if ($makePrimary === true && ! $row->is_primary) {
                $this->clearPrimary((int) $row->user_id, (int) $row->location->organization_id);
                $changes['is_primary'] = true;
            } elseif ($makePrimary === false && $row->is_primary) {
                // A user always keeps one primary location: turning it off here is not a thing (turn another on instead).
                throw ValidationException::withMessages(['is_primary' => [__('Choose another location as primary instead.')]]);
            }
            // One save, one activity-log entry with before and after.
            $row->update($changes);
        });
        app(EffectivePermissionService::class)->bump();

        $row = $row->fresh(['user']);

        return Helpers::success($this->present($row, $this->mainRoles([$row->user_id]), $this->roleNames()), 'Assignment saved');
    }

    /** DELETE /user-locations/{uuid}: the user keeps their main role and other locations. */
    public function remove(string $uuid): array
    {
        $row = $this->assignment($uuid);
        if ($this->orgRows((int) $row->user_id)->where('id', '!=', $row->id)->isEmpty()) {
            throw ValidationException::withMessages(['user' => [__('This is their only location in the organization. Remove them from the organization instead.')]]);
        }

        return app(UserRemovalService::class)->execute($row);
    }

    /** POST /user-locations/{uuid}/permissions-preview (draft overlay) */
    public function previewForAssignment(string $uuid, array $data): array
    {
        $row = $this->assignment($uuid);

        return Helpers::success($this->preview($row->user, $row->location, ['row' => $row->id] + $this->overlay($data)), 'Preview');
    }

    /** POST /locations/{uuid}/permissions-preview with user_uuid, for an assignment that does not exist yet. */
    public function previewForLocation(string $uuid, array $data): array
    {
        $location = $this->location($uuid);
        $valid = validator($data, [
            'user_uuid' => ['required_without:user_id', 'nullable', 'string', 'exists:users,uuid'],
            'user_id' => ['required_without:user_uuid', 'nullable', 'integer', 'exists:users,id'],
        ])->validate();
        $user = $this->userFrom($valid);
        if ($this->orgRows((int) $user->id)->isEmpty()) {
            abort(404, __('Record not found'));
        }
        $existing = $this->orgRows((int) $user->id)->firstWhere('location_id', $location->id);

        return Helpers::success($this->preview($user, $location, ($existing ? ['row' => $existing->id] : ['location_id' => $location->id]) + $this->overlay($data)), 'Preview');
    }

    // ------------------------------------------------------------------ internals

    /** @return array<int, array<string, mixed>> */
    private function preview(UsersModel $user, LocationsModel $location, array $overlay): array
    {
        $detail = EffectivePermissionService::instance()->explainWithOverlay($user, (int) $location->id, $overlay);
        $allowed = array_flip($detail['names']);

        return PermissionsModel::query()->orderBy('module')->orderBy('name')->get(['name', 'title', 'module'])->map(function ($p) use ($detail, $allowed) {
            $sources = $detail['sources'][$p->name] ?? [];
            $denied = $detail['denied'][$p->name] ?? [];

            return [
                'name' => $p->name,
                'label' => $p->title,
                'module' => $p->module,
                'allowed' => isset($allowed[$p->name]),
                'sources' => $sources,
                'source_text' => array_map($this->sourceText(...), $sources),
                'denied_here' => $denied !== [],
                'denied' => $denied,
            ];
        })->values()->all();
    }

    private function sourceText(array $source): string
    {
        return match (true) {
            isset($source['main_role']) => 'Main role · '.$source['main_role'],
            isset($source['custom_role']) => $source['custom_role'].(isset($source['location']) ? ' at '.$source['location'] : ''),
            isset($source['granted']) => 'Granted'.($source['granted'] !== '' ? ' at '.$source['granted'] : ''),
            default => '',
        };
    }

    /** The draft overlay a preview request carries: custom role uuids become ids. */
    private function overlay(array $data): array
    {
        $valid = validator($data, ['roles' => ['nullable', 'array'], 'roles.*' => ['string'], ...PermissionNameRules::grantsAndDenies()])->validate();
        $overlay = [];
        if (array_key_exists('roles', $valid)) {
            $overlay['roles'] = $this->resolveRoles($valid['roles'] ?? []);
        }
        foreach (['granted_permissions', 'denied_permissions'] as $key) {
            if (array_key_exists($key, $valid)) {
                $overlay[$key] = $valid[$key] ?? [];
            }
        }

        return $overlay;
    }

    /** The user a request names: the picker sends the numeric id, links carry the uuid. */
    private function userFrom(array $valid): UsersModel
    {
        return UsersModel::query()
            ->when(! empty($valid['user_uuid']), fn ($q) => $q->where('uuid', $valid['user_uuid']), fn ($q) => $q->where('id', $valid['user_id']))
            ->firstOrFail();
    }

    private function location(string $uuid): LocationsModel
    {
        $location = LocationsModel::query()->where('uuid', $uuid)->first();
        if (! $location) {
            abort(404, __('Record not found'));
        }
        LocationsAccess::assertReach((int) $location->id);

        return $location;
    }

    /** An assignment row of this organization, inside the caller's reach. */
    private function assignment(string $uuid): UserLocationsModel
    {
        $row = UserLocationsModel::query()->with(['user', 'location'])->where('uuid', $uuid)
            ->whereIn('location_id', Organizations::locationIdsIn((int) CurrentOrganization::instance()->id()))->first();
        if (! $row || ! $row->location) {
            abort(404, __('Record not found'));
        }
        LocationsAccess::assertReach((int) $row->location_id);

        return $row;
    }

    /** @return Collection<int, UserLocationsModel> */
    /**
     * The first users assigned here for the Overview's "Team here": name, initials, primary flag and a second line
     * (their custom roles here, else "<main role> (main role)").
     *
     * @return array<int, array{uuid: string, name: string, initials: string, is_primary: bool, roles: string[], main_role: string|null}>
     */
    public function team(LocationsModel $location, int $limit): array
    {
        $rows = $this->directRows($location)->take($limit);
        $main = $this->mainRoles($rows->pluck('user_id')->all());
        $roleNames = $this->roleNames();

        return $rows->map(fn (UserLocationsModel $ul) => [
            'uuid' => $ul->user->uuid,
            'name' => $ul->user->name,
            'initials' => app(LocationsTreeService::class)->initials($ul->user->name),
            'is_primary' => (bool) $ul->is_primary,
            'roles' => collect($ul->roles ?? [])->map(fn ($id) => $roleNames[$id]['name'] ?? null)->filter()->values()->all(),
            'main_role' => $main[(int) $ul->user_id]['name'] ?? null,
        ])->values()->all();
    }

    private function directRows(LocationsModel $location): Collection
    {
        return UserLocationsModel::query()->with('user')->where('location_id', $location->id)
            ->whereNotIn('user_id', [UsersModel::DEVELOPER, UsersModel::SYSTEM])->orderBy('created_at')->get()->filter(fn ($ul) => $ul->user)->values();
    }

    /** The user's live rows inside the current organization. */
    private function orgRows(int $userId): Collection
    {
        return UserLocationsModel::query()->where('user_id', $userId)
            ->whereIn('location_id', Organizations::locationIdsIn((int) CurrentOrganization::instance()->id()))
            ->orderByDesc('is_primary')->orderBy('created_at')->get();
    }

    private function clearPrimary(int $userId, int $organizationId): void
    {
        UserLocationsModel::query()->where('user_id', $userId)->where('is_primary', true)
            ->whereIn('location_id', Organizations::locationIdsIn($organizationId))->get()->each->update(['is_primary' => false]);
    }

    /**
     * @param  int[]  $userIds
     * @return array<int, array{id: int, name: string, key: string}> main role by user id
     */
    private function mainRoles(array $userIds): array
    {
        $roles = RolesModel::query()->pluck('name', 'id');
        $out = [];
        $rows = UserLocationsModel::query()->whereIn('user_id', $userIds ?: [0])
            ->whereIn('location_id', Organizations::locationIdsIn((int) CurrentOrganization::instance()->id()))
            ->orderByDesc('is_primary')->orderBy('created_at')->get();
        foreach ($rows as $ul) {
            $out[(int) $ul->user_id] ??= ['id' => (int) $ul->role_id, 'name' => $roles[$ul->role_id] ?? '', 'key' => strtolower($roles[$ul->role_id] ?? '')];
        }

        return $out;
    }

    /** @return Collection<int, array{id:int,uuid:string,name:string}> custom role id => ref, in this organization */
    private function roleNames(): Collection
    {
        return RolesModel::query()->where('role_type', 'custom')->get(['id', 'uuid', 'name'])->keyBy('id')->map(fn ($r) => ['id' => $r->id, 'uuid' => $r->uuid, 'name' => $r->name]);
    }

    /** @return array<int, array<string, mixed>> */
    private function customRoles(): array
    {
        return RolesModel::query()->where('role_type', 'custom')->where('status_id', StatusesModel::ACTIVE)->orderBy('name')->get()
            ->map(fn ($r) => ['id' => $r->id, 'uuid' => $r->uuid, 'name' => $r->name, 'description' => $r->description, 'permissions_count' => count((array) $r->permissions)])->all();
    }

    /** @return int[] ids of custom roles, validating each uuid (or numeric id) is a custom role of this organization */
    private function resolveRoles(array $given): array
    {
        $ids = [];
        foreach (array_unique($given) as $value) {
            $role = RolesModel::query()->where('role_type', 'custom')
                ->where(fn ($q) => $q->where('uuid', (string) $value)->when(is_numeric($value), fn ($q2) => $q2->orWhere('id', (int) $value)))->first();
            if (! $role) {
                throw ValidationException::withMessages(['roles' => [__('Only custom roles of this organization can be given per location.')]]);
            }
            $ids[] = (int) $role->id;
        }

        return $ids;
    }

    private function mergedOverrides(UserLocationsModel $row, array $data): array
    {
        return [
            'granted_permissions' => $data['granted_permissions'] ?? $row->granted_permissions ?? [],
            'denied_permissions' => $data['denied_permissions'] ?? $row->denied_permissions ?? [],
        ];
    }

    private function present(UserLocationsModel $ul, array $mainRoles, Collection $roleNames): array
    {
        $user = $ul->user;

        return [
            'uuid' => $ul->uuid,
            'user' => ['id' => $user->id, 'uuid' => $user->uuid, 'name' => $user->name, 'email' => $user->email, 'initials' => app(LocationsTreeService::class)->initials($user->name)],
            'main_role' => $mainRoles[(int) $ul->user_id] ?? null,
            'roles_here' => collect($ul->roles ?? [])->map(fn ($id) => $roleNames[$id] ?? null)->filter()->values()->all(),
            'granted' => array_values($ul->granted_permissions ?? []),
            'denied' => array_values($ul->denied_permissions ?? []),
            'is_primary' => (bool) $ul->is_primary,
            'since' => $ul->created_at?->toIso8601String(),
        ];
    }

    /**
     * Users assigned above, one row per user, nearest source first (prototype inheritedRows): only those with
     * custom roles there or an owner/admin main role, and not already assigned here. Overrides are merged.
     *
     * @param  int[]  $directUserIds
     * @return array<int, array<string, mixed>>
     */
    private function inheritedRows(LocationsModel $location, array $directUserIds, Collection $roleNames): array
    {
        $ancestors = LocationClosuresModel::query()->where('descendant_id', $location->id)->where('ancestor_id', '!=', $location->id)
            ->orderBy('depth')->pluck('depth', 'ancestor_id'); // nearest first
        if ($ancestors->isEmpty()) {
            return [];
        }
        $reach = array_flip(LocationsAccess::visibleIds());
        $places = LocationsModel::query()->whereIn('id', $ancestors->keys())->get()->keyBy('id');
        $rows = UserLocationsModel::query()->with('user')->whereIn('location_id', $ancestors->keys())
            ->whereNotIn('user_id', array_merge($directUserIds, [UsersModel::DEVELOPER, UsersModel::SYSTEM]))->get();
        $mainRoles = $this->mainRoles($rows->pluck('user_id')->unique()->all());

        $by = [];
        foreach ($ancestors->keys() as $ancestorId) {
            foreach ($rows->where('location_id', $ancestorId) as $ul) {
                if (! $ul->user) {
                    continue;
                }
                $main = $mainRoles[(int) $ul->user_id]['key'] ?? '';
                if (empty($ul->roles) && ! in_array($main, ['owner', 'admin'], true)) {
                    continue;
                }
                $source = ['uuid' => $places[$ancestorId]->uuid, 'name' => $places[$ancestorId]->name, 'reachable' => isset($reach[$ancestorId])];
                $key = (int) $ul->user_id;
                if (! isset($by[$key])) {
                    $by[$key] = $this->present($ul, $mainRoles, $roleNames) + ['uuid' => null, 'source' => $source, 'sources' => [$source]];
                    $by[$key]['uuid'] = null;
                    $by[$key]['is_primary'] = false;

                    continue;
                }
                $merged = &$by[$key];
                foreach ($ul->roles ?? [] as $id) {
                    if (isset($roleNames[$id]) && ! in_array($id, array_column($merged['roles_here'], 'id'), true)) {
                        $merged['roles_here'][] = $roleNames[$id];
                    }
                }
                $merged['granted'] = array_values(array_unique(array_merge($merged['granted'], $ul->granted_permissions ?? [])));
                $merged['denied'] = array_values(array_unique(array_merge($merged['denied'], $ul->denied_permissions ?? [])));
                $merged['sources'][] = $source;
                unset($merged);
            }
        }

        return array_values($by);
    }
}
