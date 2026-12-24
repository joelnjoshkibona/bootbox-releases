<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;

/**
 * Everyone who belongs to one organization, as the approval engine sees them: each member's main role
 * (role_id of their primary row, org-wide), the custom roles they hold at each location, and whether they are active
 * (an invited user who has not set a password yet is not). Built once per operation and passed along, so a list of
 * requests reads the organization's users once.
 */
class ApprovalRoster
{
    /** @var array<int, object> user id => {id, uuid, name, email, phone, active, main: ?string, rows: [{location_id, roles: int[]}]} */
    public array $members = [];

    /** @var array<int, object> role id => {id, uuid, name, role_type, key, active} */
    private array $roles = [];

    /** @var array<int, string> */
    private array $locationNames = [];

    /** @var array<int, int[]> location id => itself and its ancestors */
    private array $chains = [];

    /** @var array<string, string[]> */
    private array $permissions = [];

    private ?array $pushUsers = null;

    public function __construct(public readonly int $organizationId)
    {
        $locationIds = DB::table('locations')->where('organization_id', $organizationId)->whereNull('deleted_at')->pluck('name', 'id');
        $this->locationNames = $locationIds->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])->all();

        $rows = DB::table('user_locations')
            ->join('users', 'users.id', '=', 'user_locations.user_id')
            ->whereNull('user_locations.deleted_at')->whereNull('users.deleted_at')
            ->whereIn('user_locations.location_id', array_keys($this->locationNames))
            ->orderByDesc('user_locations.is_primary')->orderBy('user_locations.created_at')->orderBy('user_locations.id')
            ->get(['user_locations.user_id', 'user_locations.location_id', 'user_locations.role_id', 'user_locations.roles',
                'users.uuid', 'users.name', 'users.email', 'users.phone', 'users.status_id']);

        $roleIds = [];
        foreach ($rows as $row) {
            $roleIds[] = (int) $row->role_id;
            foreach ($this->decode($row->roles) as $id) {
                $roleIds[] = (int) $id;
            }
        }
        $this->loadRoles(array_values(array_unique(array_filter($roleIds))));

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            if (! isset($this->members[$userId])) {
                // The first row (primary first) carries the main role (as EffectivePermissionService reads it).
                $main = $this->roles[(int) $row->role_id] ?? null;
                $this->members[$userId] = (object) [
                    'id' => $userId,
                    'uuid' => (string) $row->uuid,
                    'name' => (string) $row->name,
                    'email' => $row->email ?: null,
                    'phone' => $row->phone ?: null,
                    'active' => (string) $row->status_id === StatusesModel::ACTIVE,
                    'main' => $main && $main->role_type === 'system' && $main->active ? $main->key : null,
                    'rows' => [],
                ];
            }

            $custom = [];
            foreach (array_merge([(int) $row->role_id], array_map('intval', $this->decode($row->roles))) as $roleId) {
                $role = $this->roles[$roleId] ?? null;
                if ($role && $role->role_type !== 'system' && $role->active) {
                    $custom[] = $roleId;
                }
            }
            $this->members[$userId]->rows[] = (object) ['location_id' => (int) $row->location_id, 'roles' => array_values(array_unique($custom))];
        }
    }

    public static function for(int $organizationId): self
    {
        return new self($organizationId);
    }

    public function member(int $userId): ?object
    {
        return $this->members[$userId] ?? null;
    }

    /** @return object[] active members, by name */
    public function active(): array
    {
        $active = array_values(array_filter($this->members, fn ($m) => $m->active));
        usort($active, fn ($a, $b) => strcasecmp($a->name, $b->name) ?: $a->id <=> $b->id);

        return $active;
    }

    public function mainOf(int $userId): ?string
    {
        return $this->members[$userId]->main ?? null;
    }

    public function isOwner(int $userId): bool
    {
        return $this->mainOf($userId) === RolesModel::OWNER;
    }

    public function isOwnerOrAdmin(int $userId): bool
    {
        return in_array($this->mainOf($userId), [RolesModel::OWNER, RolesModel::ADMIN], true);
    }

    public function role(int $roleId): ?object
    {
        if (! array_key_exists($roleId, $this->roles)) {
            $this->loadRoles([$roleId]);
        }

        return $this->roles[$roleId] ?? null;
    }

    public function locationName(?int $locationId): ?string
    {
        return $locationId ? ($this->locationNames[$locationId] ?? null) : null;
    }

    /** The location and every ancestor of it; null means the organization's root. */
    public function chain(?int $locationId): array
    {
        $locationId ??= $this->organizationId;
        if (! isset($this->chains[$locationId])) {
            $this->chains[$locationId] = DB::table('location_closures')->where('descendant_id', $locationId)->pluck('ancestor_id')
                ->push($locationId)->map(fn ($id) => (int) $id)->unique()->values()->all();
        }

        return $this->chains[$locationId];
    }

    /** The member's permission names at a location, or across the organization when $locationId is null. */
    public function permissionsOf(int $userId, ?int $locationId): array
    {
        $key = $userId.':'.($locationId ?? 'org');
        if (! isset($this->permissions[$key])) {
            $user = UsersModel::withoutGlobalScopes()->find($userId);
            $service = EffectivePermissionService::instance();
            $this->permissions[$key] = ! $user ? [] : ($locationId === null
                ? $service->orgWide($user, $this->organizationId)
                : $service->at($user, $locationId, $this->organizationId));
        }

        return $this->permissions[$key];
    }

    /** Whether the user has the phone app: an active device token; without one, push is skipped as "no phone app". */
    public function hasPush(int $userId): bool
    {
        $this->pushUsers ??= DB::table('user_device_tokens')->whereIn('user_id', array_keys($this->members))
            ->where('is_active', true)->whereNull('deleted_at')->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->all();

        return in_array($userId, $this->pushUsers, true);
    }

    /** @return array{uuid: string, name: string, initials: string} */
    public function user(int $userId): array
    {
        $m = $this->members[$userId] ?? null;
        $name = $m->name ?? (string) DB::table('users')->where('id', $userId)->value('name');
        $uuid = $m->uuid ?? (string) DB::table('users')->where('id', $userId)->value('uuid');

        return ['uuid' => $uuid, 'name' => $name, 'initials' => self::initials($name)];
    }

    public static function initials(string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: []));
        if (! $parts) {
            return '';
        }
        $first = mb_substr($parts[0], 0, 1);
        $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    private function loadRoles(array $ids): void
    {
        if (! $ids) {
            return;
        }
        foreach ($ids as $id) {
            $this->roles[$id] ??= null;
        }
        $rows = DB::table('roles')->whereIn('id', $ids)->whereNull('deleted_at')
            ->get(['id', 'uuid', 'name', 'role_type', 'status_id', 'organization_id']);
        foreach ($rows as $role) {
            if ($role->organization_id !== null && (int) $role->organization_id !== $this->organizationId) {
                continue;
            }
            $this->roles[(int) $role->id] = (object) [
                'id' => (int) $role->id,
                'uuid' => (string) $role->uuid,
                'name' => (string) $role->name,
                'role_type' => (string) $role->role_type,
                'key' => RolesModel::keyFor((string) $role->name),
                'active' => (string) $role->status_id === StatusesModel::ACTIVE,
            ];
        }
    }

    private function decode(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? array_values($value) : [];
    }
}
