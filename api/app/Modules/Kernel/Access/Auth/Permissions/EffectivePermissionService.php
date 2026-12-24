<?php

namespace App\Modules\Kernel\Access\Auth\Permissions;

use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The one place that decides what a user may do.
 *
 * At a location L the permissions are
 *   (main role + custom roles + granted permissions of every assignment row at L or an ancestor of L)
 *   MINUS (denied permissions of those same rows);
 * a deny anywhere on the path wins. The organization-wide set (menus, profile) is the union of
 * that over every location the user is assigned to in the organization. Only Active roles grant
 * anything. The developer account holds every permission of the developer role in every organization and at every
 * location, assigned there or not (replacing an earlier rule that asked only whether they were in it).
 *
 * The permission gate, the profile, the menus, "view as" and the role previews all read through
 * here. Results are cached per (user, organization, location) in the app cache under a version
 * key that bump() raises whenever an input changes (roles, assignments, permissions, location
 * parentage); the model events that call it are registered in ApplicationServiceProvider.
 */
class EffectivePermissionService
{
    private const VERSION_KEY = 'effective-permissions:version';

    private const TTL_SECONDS = 3600;

    public static function instance(): self
    {
        return app(self::class);
    }

    /** Invalidate every cached result (an input changed). */
    public function bump(): void
    {
        Cache::add(self::VERSION_KEY, 1);
        try {
            Cache::increment(self::VERSION_KEY);
        } catch (\Throwable) {
            Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 1) + 1);
        }
    }

    // ---------------------------------------------------------------- public API

    /**
     * Permission names of $user at one location. Empty when the user has no assignment at the
     * location or above, or when $organizationId is given and the location belongs to another one.
     *
     * @return string[]
     */
    public function at(UsersModel $user, int $locationId, ?int $organizationId = null): array
    {
        $locationOrg = $this->organizationOf($locationId);
        if (! $locationOrg || ($organizationId !== null && $organizationId !== $locationOrg)) {
            return [];
        }
        if ($this->isDeveloper($user)) {
            return $this->developerNames();
        }

        return $this->cached($user, $locationOrg, $locationId, fn () => $this->evaluate((int) $user->id, $locationOrg, $locationId)['names']);
    }

    /**
     * Organization-wide permission names: the union of at() over each location the user is
     * assigned to in the organization.
     *
     * @return string[]
     */
    public function orgWide(UsersModel $user, int $organizationId): array
    {
        if ($this->isDeveloper($user)) {
            return $this->developerNames();
        }

        return $this->cached($user, $organizationId, null, function () use ($user, $organizationId) {
            $names = [];
            foreach ($this->assignedLocationIds((int) $user->id, $organizationId) as $locationId) {
                $names = array_merge($names, $this->evaluate((int) $user->id, $organizationId, $locationId)['names']);
            }

            return $this->normalize($names);
        });
    }

    /**
     * What the permission gate asks. With a location (X-Location-Id) it is at(); without, orgWide()
     * of the request's organization (or of every organization the user belongs to when none is current).
     */
    public function allows(UsersModel $user, string $permission, ?int $locationId = null, ?int $organizationId = null): bool
    {
        if (in_array($permission, $this->ownForRequest($user, $locationId, $organizationId), true)) {
            return true;
        }
        // on a delegator's rights alone: allowed, and the audit records it as done on their behalf
        foreach ($this->borrowed($user, $locationId, $organizationId) as $delegatorId => $names) {
            if (in_array($permission, $names, true)) {
                app(DelegatedRights::class)->markUsed($delegatorId);

                return true;
            }
        }

        return false;
    }

    /**
     * The names for a request: at() with a location, else orgWide() of the current organization.
     *
     * @return string[]
     */
    public function forRequest(UsersModel $user, ?int $locationId = null, ?int $organizationId = null): array
    {
        $names = $this->ownForRequest($user, $locationId, $organizationId);
        foreach ($this->borrowed($user, $locationId, $organizationId) as $more) {
            $names = array_merge($names, $more);
        }

        return $this->normalize($names);
    }

    /**
     * what $user has of the users they act as now, per delegator id (none when acting-as is off): each one's
     * own names for this request, less what never passes. Merged outside the cache, read per request.
     *
     * @return array<int, string[]>
     */
    public function borrowed(UsersModel $user, ?int $locationId = null, ?int $organizationId = null): array
    {
        $acting = app(DelegatedRights::class);
        $organizationId ??= CurrentOrganization::instance()->id();
        $out = [];
        foreach ($acting->for($user, $organizationId) as $a) {
            $names = $acting->own(fn () => $this->ownForRequest($a['user'], $locationId, $organizationId));
            $out[(int) $a['user']->id] = array_values(array_filter($names, fn (string $n) => $acting->passes($n)));
        }

        return $out;
    }

    /** The user's own names for a request (no borrowing). */
    private function ownForRequest(UsersModel $user, ?int $locationId = null, ?int $organizationId = null): array
    {
        $organizationId ??= CurrentOrganization::instance()->id();

        if ($locationId !== null) {
            return $this->at($user, $locationId, $organizationId);
        }

        if ($organizationId !== null) {
            return $this->orgWide($user, $organizationId);
        }

        $names = [];
        foreach (Organizations::idsFor($user) as $id) {
            $names = array_merge($names, $this->orgWide($user, (int) $id));
        }

        return $this->normalize($names);
    }

    /**
     * Where each permission comes from, for the assignment sheet. With no location it covers the
     * organization-wide set (every assigned location together).
     *
     * @return array<string, array{allowed: bool, sources: array, denied: array}> keyed by permission name.
     *                                                                            sources: ['main_role' => 'Admin'] | ['custom_role' => 'Zone manager', 'location' => 'Northern Zone'] | ['granted' => 'Arusha Branch'];
     *                                                                            denied: ['denied' => 'Arusha Branch']
     */
    public function explain(UsersModel $user, ?int $locationId = null, ?int $organizationId = null): array
    {
        $organizationId ??= $locationId !== null ? $this->organizationOf($locationId) : CurrentOrganization::instance()->id();
        if (! $organizationId) {
            return [];
        }
        if ($locationId !== null && $this->organizationOf($locationId) !== $organizationId) {
            return [];
        }

        if ($this->isDeveloper($user)) {
            $out = [];
            foreach ($this->developerNames() as $name) {
                $out[$name] = ['allowed' => true, 'sources' => [['main_role' => 'DEVELOPER']], 'denied' => []];
            }

            return $out;
        }

        $locations = $locationId !== null ? [$locationId] : $this->assignedLocationIds((int) $user->id, $organizationId);
        $out = [];
        foreach ($locations as $id) {
            $detail = $this->evaluate((int) $user->id, $organizationId, $id);
            foreach ($detail['sources'] as $name => $sources) {
                $out[$name]['sources'] = $this->mergeUnique($out[$name]['sources'] ?? [], $sources);
            }
            foreach ($detail['denied'] as $name => $denied) {
                $out[$name]['denied'] = $this->mergeUnique($out[$name]['denied'] ?? [], $denied);
            }
            foreach ($detail['names'] as $name) {
                $out[$name]['allowed'] = true;
            }
        }

        foreach ($out as $name => $row) {
            $out[$name] = ['allowed' => $row['allowed'] ?? false, 'sources' => $row['sources'] ?? [], 'denied' => $row['denied'] ?? []];
        }
        ksort($out);

        return $out;
    }

    /**
     * A role preview: a synthetic user holding one main role plus an optional custom
     * role. Reach is a matter of the location scope, not of the names.
     *
     * @return string[]
     */
    public function forRolePreview(string $mainRoleKey, ?int $customRoleId = null, ?int $locationId = null): array
    {
        $roleIds = array_filter([MainRoles::idFor($mainRoleKey), $customRoleId]);
        if (! $roleIds) {
            return [];
        }

        $names = [];
        $roles = DB::table('roles')->whereIn('id', $roleIds)->where('status_id', StatusesModel::ACTIVE)->whereNull('deleted_at')->get();
        foreach ($roles as $role) {
            $names = array_merge($names, $this->list($role->permissions));
        }

        return $this->normalize($names);
    }

    /**
     * at() with a hypothetical change to one assignment row, for the live preview of the
     * assignment sheet. $overlay may carry `row` (uuid of an existing row of the user; else a new
     * row at `location_id` / $locationId), and any of `role_id`, `roles`, `granted_permissions`,
     * `denied_permissions`, which replace the stored values. Never cached.
     *
     * @param  array{row?: string, location_id?: int, role_id?: int, roles?: int[], granted_permissions?: string[], denied_permissions?: string[]}  $overlay
     * @return string[]
     */
    public function preview(UsersModel $user, int $locationId, array $overlay): array
    {
        $organizationId = $this->organizationOf($locationId);
        if (! $organizationId) {
            return [];
        }

        return $this->evaluate((int) $user->id, $organizationId, $locationId, $overlay)['names'];
    }

    /**
     * preview() with where each permission comes from, for the assignment sheet's live list.
     *
     * @return array{names: string[], sources: array<string, array>, denied: array<string, array>}
     */
    public function explainWithOverlay(UsersModel $user, int $locationId, array $overlay): array
    {
        $organizationId = $this->organizationOf($locationId);
        if (! $organizationId) {
            return ['names' => [], 'sources' => [], 'denied' => []];
        }

        return $this->evaluate((int) $user->id, $organizationId, $locationId, $overlay);
    }

    // ---------------------------------------------------------------- internals

    private function isDeveloper(UsersModel $user): bool
    {
        return (string) $user->id === UsersModel::DEVELOPER;
    }

    /** everything the developer role holds (the whole catalog, platform tools included), wherever it is asked. */
    private function developerNames(): array
    {
        return Cache::remember(sprintf('effective-permissions:%d:developer', (int) Cache::get(self::VERSION_KEY, 1)), self::TTL_SECONDS, function () {
            $role = DB::table('roles')->where('id', RolesModel::DEVELOPER)->where('status_id', StatusesModel::ACTIVE)->whereNull('deleted_at')->first();

            return $role ? $this->normalize($this->list($role->permissions)) : [];
        });
    }

    private function cached(UsersModel $user, int $organizationId, ?int $locationId, \Closure $compute): array
    {
        $key = sprintf('effective-permissions:%d:%d:%d:%s', (int) Cache::get(self::VERSION_KEY, 1), $user->id, $organizationId, $locationId ?? 'all');

        return Cache::remember($key, self::TTL_SECONDS, $compute);
    }

    private function organizationOf(int $locationId): ?int
    {
        $id = DB::table('locations')->where('id', $locationId)->value('organization_id');

        return $id ? (int) $id : null;
    }

    /** @return int[] */
    private function assignedLocationIds(int $userId, int $organizationId): array
    {
        return $this->rows($userId, $organizationId)->pluck('location_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** The user's live assignment rows inside one organization, JSON decoded. */
    private function rows(int $userId, int $organizationId): Collection
    {
        return DB::table('user_locations')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->whereIn('location_id', DB::table('locations')->select('id')->where('organization_id', $organizationId))
            ->orderByDesc('is_primary')->orderBy('created_at')
            ->get()
            ->map(fn ($row) => $this->decode($row));
    }

    private function decode(object $row): object
    {
        $row->roles = $this->list($row->roles ?? null);
        $row->granted_permissions = $this->list($row->granted_permissions ?? null);
        $row->denied_permissions = $this->list($row->denied_permissions ?? null);

        return $row;
    }

    private function list(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? array_values($value) : [];
    }

    /** The location itself and every ancestor, via location_closures. */
    private function pathTo(int $locationId): array
    {
        return DB::table('location_closures')->where('descendant_id', $locationId)->pluck('ancestor_id')
            ->push($locationId)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * @return array{names: string[], sources: array<string, array>, denied: array<string, array>}
     */
    private function evaluate(int $userId, int $organizationId, int $locationId, ?array $overlay = null): array
    {
        $rows = $this->rows($userId, $organizationId);
        $rows = $overlay === null ? $rows : $this->applyOverlay($rows, $overlay, $userId, $locationId);

        $path = $this->pathTo($locationId);
        $applicable = $rows->filter(fn ($row) => in_array((int) $row->location_id, $path, true))->values();
        if ($applicable->isEmpty()) {
            return ['names' => [], 'sources' => [], 'denied' => []];
        }

        $mainRoleId = $rows->first()?->role_id;
        $locationNames = DB::table('locations')->whereIn('id', $applicable->pluck('location_id')->unique())->pluck('name', 'id');

        // role id => [location names it applies at]; the main role applies to the whole user.
        $roleLocations = [];
        if ($mainRoleId) {
            $roleLocations[(int) $mainRoleId] = [null];
        }
        foreach ($applicable as $row) {
            foreach (array_filter(array_merge([$row->role_id], $row->roles)) as $roleId) {
                $roleLocations[(int) $roleId][] = $locationNames[$row->location_id] ?? null;
            }
        }

        $roles = DB::table('roles')->whereIn('id', array_keys($roleLocations))
            ->where('status_id', StatusesModel::ACTIVE)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $organizationId))
            ->get();

        $sources = [];
        foreach ($roles as $role) {
            foreach ($this->list($role->permissions) as $name) {
                // Platform tools only ever come from the developer role, whatever a role row holds.
                if (MainRoles::isPlatformOnly((string) $name) && (string) $role->id !== RolesModel::DEVELOPER) {
                    continue;
                }
                foreach (array_unique($roleLocations[(int) $role->id], SORT_REGULAR) as $at) {
                    $isMain = $role->role_type === 'system' || (int) $role->id === (int) $mainRoleId;
                    $sources[$name][] = $isMain
                        ? ['main_role' => $role->name]
                        : array_filter(['custom_role' => $role->name, 'location' => $at]);
                }
            }
        }

        $denied = [];
        foreach ($applicable as $row) {
            $where = $locationNames[$row->location_id] ?? '';
            foreach ($row->granted_permissions as $name) {
                if (MainRoles::isPlatformOnly((string) $name)) {
                    continue;
                }
                $sources[$name][] = ['granted' => $where];
            }
            foreach ($row->denied_permissions as $name) {
                $denied[$name][] = ['denied' => $where];
            }
        }

        foreach ($sources as $name => $list) {
            $sources[$name] = $this->mergeUnique([], $list);
        }

        $names = array_values(array_diff(array_keys($sources), array_keys($denied)));

        return ['names' => $this->normalize($names), 'sources' => $sources, 'denied' => $denied];
    }

    private function applyOverlay(Collection $rows, array $overlay, int $userId, int $locationId): Collection
    {
        $changes = array_intersect_key($overlay, array_flip(['role_id', 'roles', 'granted_permissions', 'denied_permissions']));

        if (! empty($overlay['row'])) {
            return $rows->map(function ($row) use ($overlay, $changes) {
                if ($row->id === $overlay['row']) {
                    foreach ($changes as $key => $value) {
                        $row->{$key} = $key === 'role_id' ? $value : array_values((array) $value);
                    }
                }

                return $row;
            });
        }

        $new = (object) [
            'id' => null,
            'user_id' => $userId,
            'location_id' => $overlay['location_id'] ?? $locationId,
            'role_id' => $overlay['role_id'] ?? null,
            'is_primary' => $rows->isEmpty(),
            'roles' => array_values((array) ($overlay['roles'] ?? [])),
            'granted_permissions' => array_values((array) ($overlay['granted_permissions'] ?? [])),
            'denied_permissions' => array_values((array) ($overlay['denied_permissions'] ?? [])),
        ];

        return $rows->push($new);
    }

    /** @return string[] */
    private function normalize(array $names): array
    {
        $names = array_values(array_unique(array_filter($names, 'is_string')));
        sort($names);

        return $names;
    }

    private function mergeUnique(array $into, array $more): array
    {
        foreach ($more as $item) {
            if (! in_array($item, $into, true)) {
                $into[] = $item;
            }
        }

        return $into;
    }
}
