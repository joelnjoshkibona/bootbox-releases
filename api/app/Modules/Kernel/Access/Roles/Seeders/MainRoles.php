<?php

namespace App\Modules\Kernel\Access\Roles\Seeders;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;

/**
 * The four main (system) roles every user of an organization holds, shared by all organizations
 * (organization_id NULL). Permission sets are the prototype's ROLES (parts_shell.js).
 * The prototype's permission names are mapped onto the permissions that exist (PERMISSION_MAP).
 */
class MainRoles
{
    /** Prototype permission names (PERMS in parts_shell.js) → the API permissions that exist today. A name with no entry stands for itself when it exists. */
    public const PERMISSION_MAP = [
        'Users.list' => ['Users.list', 'Users.view'],
        'Users.invite' => ['Users.create', 'Users.edit', 'Users.delete', 'Users.resendInvitation'],
        'Roles.list' => ['Roles.list', 'Roles.view'],
        'Roles.manage' => ['Roles.create', 'Roles.edit', 'Roles.delete'],
        'Permissions.list' => ['Permissions.list', 'Permissions.view'],
        'Locations.list' => ['Locations.list', 'Locations.view', 'LocationTypes.list', 'LocationTypes.view'],
        'Locations.manage' => ['Locations.create', 'Locations.edit', 'Locations.delete'],
        'Locations.assign' => ['UserLocations.list', 'UserLocations.view', 'UserLocations.create', 'UserLocations.edit', 'UserLocations.delete'],
        'Countries.list' => ['Countries.list', 'Countries.view'],
        'PhoneReleases.list' => ['PhoneReleases.list', 'PhoneReleases.view'],
        'PhoneReleases.publish' => ['PhoneReleases.create', 'PhoneReleases.edit'],
        'Reports.list' => ['Reports.list', 'Reports.view'],
        'Logs.list' => ['Logs.list', 'Logs.view'],
        'Queue.list' => ['QueueManager.list', 'QueueManager.view'],
        'Queue.retry' => ['QueueManager.create'], // the retry route checks QueueManager.create
        'ScheduledTasks.list' => ['ScheduledTasks.list', 'ScheduledTasks.view'],
        'Notifications.list' => ['Notifications.list', 'Notifications.view'],
        'Announcements.send' => ['Announcements.list', 'Announcements.view', 'Announcements.create', 'Announcements.send'],
        'Media.list' => ['Media.list', 'Media.view', 'Media.create'],
        'Requests.list' => ['Requests.list', 'Requests.view', 'Requests.act'],
        'Requests.create' => ['Requests.create'],
        'Delegations.list' => ['ApprovalDelegations.list', 'ApprovalDelegations.view', 'ApprovalDelegations.create', 'ApprovalDelegations.edit'],
        'RequestTypes.list' => ['RequestTypes.list', 'RequestTypes.view', 'RequestTypeSteps.list', 'RequestTypeSteps.view'],
        'RequestTypes.manage' => ['RequestTypes.create', 'RequestTypes.edit', 'RequestTypes.delete', 'RequestTypeSteps.create', 'RequestTypeSteps.edit', 'RequestTypeSteps.delete'],
        'Settings.manage' => ['Settings.list', 'Settings.view', 'Settings.edit'],
    ];

    /**
     * Platform tools, held by no organization role (only the developer role gets them): Menu Management, the
     * server-wide logs, queue and scheduled tasks, whose rows belong to no one organization, and (by their module.json)
     * the notification actions and their message mappings, one list for every organization. A product module
     * joins them with "platform_only": true in its module.json; read the full list with platformOnlyModules().
     */
    public const PLATFORM_ONLY_MODULES = ['Menus', 'Logs', 'QueueManager', 'ScheduledTasks'];

    /** the core platform tools plus every enabled module whose module.json says "platform_only": true. */
    public static function platformOnlyModules(): array
    {
        $declared = array_keys(array_filter(ModuleRegistry::enabled(), fn (array $m) => ($m['manifest']['platform_only'] ?? false) === true));

        return array_values(array_unique([...self::PLATFORM_ONLY_MODULES, ...$declared]));
    }

    /** Whether a permission name (Module.action) belongs to a platform tool. */
    public static function isPlatformOnly(string $name): bool
    {
        return in_array(strstr($name, '.', true) ?: $name, self::platformOnlyModules(), true);
    }

    /** key => [name, description, permissions ('*' = every permission)] */
    public const ROLES = [
        RolesModel::OWNER => ['Owner', 'Everything, including billing and deleting the organization.', '*'],
        RolesModel::ADMIN => ['Admin', 'Runs the organization: users, roles, settings and system pages.', '*'],
        RolesModel::EDITOR => ['Editor', 'Does the day-to-day work and reads reports.', ['Users.list', 'Locations.list', 'Countries.list', 'Reports.list', 'Media.list', 'Notifications.list', 'Requests.list', 'Requests.create', 'Delegations.list', 'Calendar.list']],
        RolesModel::VIEWER => ['Viewer', 'Reads reports only.', ['Reports.list', 'Notifications.list', 'Requests.list', 'Calendar.list']],
    ];

    /** The platform's own main roles (ROLES) that a product main role may start from ("base"). */
    public const BASES = [RolesModel::EDITOR, RolesModel::VIEWER];

    /** @var array<string, array{0: string, 1: string, 2: string[]|string}>|null */
    private static ?array $declared = null;

    /** @var array{hide: string[], invite: string}|null */
    private static ?array $choices = null;

    /** @var string|null the module list the cache was built from */
    private static ?string $declaredFor = null;

    /**
     * every main role, the platform's (ROLES) then the product's, in module order. A module declares product main
     * roles in its module.json:
     *
     *   "main_roles": { "<key>": { "name": "...", "description": "...", "base": "viewer", "permissions": ["Settings.list"] } }
     *
     * key: lower-case letters, digits and underscores; name: shown everywhere, its lower-case form is unique; base (editor,
     * viewer or none; default viewer): the platform role's own set the role starts from; permissions (optional): other
     * modules' permissions it starts with too, such as Settings.list for a role that keeps a module's Settings tab (a
     * module's role_defaults give only its own). What it gets of a module's permissions comes from that module's
     * "role_defaults.<key>", like the platform's roles. A repeated key or name, a platform key, a platform tool's
     * permission, or a role_defaults key no role has, fails loudly.
     *
     * @param  array<string, array>|null  $modules  ModuleRegistry entries (default: the enabled modules)
     * @return array<string, array{0: string, 1: string, 2: string[]|string}> key => [name, description, permissions]
     */
    public static function roles(?array $modules = null): array
    {
        if ($modules !== null) {
            return self::ROLES + self::declaredRoles($modules);
        }
        $enabled = ModuleRegistry::enabled();
        $signature = implode(',', array_keys($enabled));
        if (self::$declared === null || self::$declaredFor !== $signature) {
            self::$declared = self::declaredRoles($enabled);
            self::$declaredFor = $signature;
            self::$choices = null;
        }

        return self::ROLES + self::$declared;
    }

    /**
     * The platform permissions a product sets for one of the platform's roles, in place of the platform's own set; null
     * when no module does. One module says it in its module.json, with the names in PERMISSION_MAP or permissions as they are:
     *
     *   "core_permissions": { "admin": ["Users.list", "Notifications.list", "Requests.list"] }
     *
     * That Admin runs the product's records without inviting users, changing roles or saving settings. The product's own
     * permissions are not part of the list: Admin holds them all, and Editor and Viewer get theirs from "role_defaults".
     * The Owner always holds everything.
     *
     * @param  array<string, array>|null  $modules  ModuleRegistry entries (default: the enabled modules)
     * @return string[]|null
     */
    public static function corePermissions(string $key, ?array $modules = null): ?array
    {
        $names = null;
        $from = null;
        foreach ($modules ?? ModuleRegistry::enabled() as $moduleKey => $module) {
            $declared = (array) ($module['manifest']['core_permissions'] ?? []);
            foreach (array_keys($declared) as $role) {
                if (! in_array($role, [RolesModel::ADMIN, RolesModel::EDITOR, RolesModel::VIEWER], true)) {
                    throw new \RuntimeException("core_permissions in module {$moduleKey}: '{$role}' (admin, editor or viewer; the Owner holds everything)");
                }
            }
            if (! array_key_exists($key, $declared)) {
                continue;
            }
            if ($from !== null) {
                throw new \RuntimeException("core_permissions: '{$key}' is set by both module {$from} and module {$moduleKey}");
            }
            $from = $moduleKey;
            $names = [];
            foreach ((array) $declared[$key] as $name) {
                if (! is_string($name) || ! preg_match('/^[A-Za-z][A-Za-z0-9]*\.[A-Za-z][A-Za-z0-9_.]*$/', $name)) {
                    throw new \RuntimeException("core_permissions in module {$moduleKey}: '{$key}' lists '".json_encode($name)."', not a permission name (Module.action)");
                }
                if (self::isPlatformOnly($name)) {
                    throw new \RuntimeException("core_permissions in module {$moduleKey}: '{$key}' cannot hold the platform tool permission '{$name}'");
                }
                $names[] = $name;
            }
        }

        return $names;
    }

    /** Forget the cached product main roles (tests that change the enabled modules). */
    public static function forget(): void
    {
        self::$declared = null;
        self::$declaredFor = null;
        self::$choices = null;
    }

    /** The product main roles' keys, in declaration order. */
    public static function productKeys(?array $modules = null): array
    {
        return array_values(array_diff(array_keys(self::roles($modules)), array_keys(self::ROLES)));
    }

    /**
     * Which main roles a user may be given, and the one an invitation starts with. A product with main roles of its own may
     * leave the platform's Editor or Viewer out; one module says it in its module.json:
     *
     *   "role_choices": { "hide": ["editor"], "invite": "coordinator" }
     *
     * Every picker leaves a hidden role out and the server refuses to give it; a user who holds it keeps it. Without
     * "invite" an invitation starts with Editor, else Viewer, else the product's first role.
     *
     * @param  array<string, array>|null  $modules  ModuleRegistry entries (default: the enabled modules)
     * @return array{hide: string[], invite: string}
     */
    public static function choices(?array $modules = null): array
    {
        $roles = self::roles($modules); // first: it forgets the choices when the enabled modules changed
        if ($modules === null && self::$choices !== null) {
            return self::$choices;
        }
        $said = null;
        $from = null;
        foreach ($modules ?? ModuleRegistry::enabled() as $moduleKey => $module) {
            if (! isset($module['manifest']['role_choices'])) {
                continue;
            }
            if ($from !== null) {
                throw new \RuntimeException("role_choices: set by both module {$from} and module {$moduleKey}");
            }
            $from = $moduleKey;
            $said = (array) $module['manifest']['role_choices'];
        }
        $hide = array_values(array_unique((array) ($said['hide'] ?? [])));
        foreach ($hide as $key) {
            if (! in_array($key, [RolesModel::EDITOR, RolesModel::VIEWER], true)) {
                throw new \RuntimeException("role_choices in module {$from}: 'hide' lists ".json_encode($key).' (editor or viewer)');
            }
        }
        $invite = $said['invite'] ?? null;
        if ($invite !== null && (! is_string($invite) || ! isset($roles[$invite]) || $invite === RolesModel::OWNER || in_array($invite, $hide, true))) {
            throw new \RuntimeException("role_choices in module {$from}: 'invite' is ".json_encode($invite).', not a main role an invitation can start with');
        }
        $invite ??= array_values(array_diff([RolesModel::EDITOR, RolesModel::VIEWER, ...array_keys(array_diff_key($roles, self::ROLES)), RolesModel::ADMIN], $hide))[0];
        $out = ['hide' => $hide, 'invite' => $invite];
        if ($modules === null) {
            self::$choices = $out;
        }

        return $out;
    }

    /** @return string[] the keys of the main roles a user may be given, in order; $held is the role they have, which stays a choice */
    public static function offered(?string $held = null): array
    {
        return array_values(array_diff(array_keys(self::roles()), array_diff(self::choices()['hide'], [$held])));
    }

    /** Whether a key is a main role (the platform's or a product's). */
    public static function isMainKey(string $key): bool
    {
        return isset(self::roles()[$key]);
    }

    /** The key of a main role by its name: a product role's declared key, else the name in lower case. */
    public static function keyByName(string $name): string
    {
        $lower = mb_strtolower(trim($name));
        foreach (self::declaredOrEmpty() as $key => [$roleName]) {
            if (mb_strtolower($roleName) === $lower) {
                return $key;
            }
        }

        return $lower;
    }

    /** @return array<string, array{0: string, 1: string, 2: string[]|string}> */
    private static function declaredOrEmpty(): array
    {
        try {
            return array_diff_key(self::roles(), self::ROLES);
        } catch (\Throwable) {
            return []; // before the registry is ready (very early boot); keyFor falls back to the lower-case name
        }
    }

    /**
     * @param  array<string, array>  $modules
     * @return array<string, array{0: string, 1: string, 2: string[]}>
     */
    private static function declaredRoles(array $modules): array
    {
        $out = [];
        $where = [];
        $names = array_map(fn ($r) => mb_strtolower($r[0]), self::ROLES) + ['developer' => 'developer'];
        foreach ($modules as $moduleKey => $module) {
            foreach ((array) ($module['manifest']['main_roles'] ?? []) as $key => $role) {
                $key = (string) $key;
                $from = "module {$moduleKey}";
                if (! preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
                    throw new \RuntimeException("main_roles in {$from}: the key '{$key}' must be lower-case letters, digits and underscores");
                }
                if (isset(self::ROLES[$key]) || $key === 'developer') {
                    throw new \RuntimeException("main_roles in {$from}: '{$key}' is a platform role");
                }
                if (isset($out[$key])) {
                    throw new \RuntimeException("main_roles: '{$key}' is declared by both {$where[$key]} and {$from}");
                }
                $name = trim((string) ($role['name'] ?? ''));
                if ($name === '') {
                    throw new \RuntimeException("main_roles in {$from}: '{$key}' needs a name");
                }
                if (in_array(mb_strtolower($name), $names, true)) {
                    throw new \RuntimeException("main_roles in {$from}: the name '{$name}' is already a main role's");
                }
                $base = (string) ($role['base'] ?? RolesModel::VIEWER);
                if ($base !== 'none' && ! in_array($base, self::BASES, true)) {
                    throw new \RuntimeException("main_roles in {$from}: '{$key}' has base '{$base}' (editor, viewer or none)");
                }
                $extra = [];
                foreach ((array) ($role['permissions'] ?? []) as $permission) {
                    if (! is_string($permission) || ! preg_match('/^[A-Za-z][A-Za-z0-9]*\.[A-Za-z][A-Za-z0-9_.]*$/', $permission)) {
                        throw new \RuntimeException("main_roles in {$from}: '{$key}' lists '".json_encode($permission)."', not a permission name (Module.action)");
                    }
                    if (self::isPlatformOnly($permission)) {
                        throw new \RuntimeException("main_roles in {$from}: '{$key}' cannot hold the platform tool permission '{$permission}'");
                    }
                    $extra[] = $permission;
                }
                $out[$key] = [$name, (string) ($role['description'] ?? ''), array_values(array_unique(array_merge($base === 'none' ? [] : self::ROLES[$base][2], $extra)))];
                $where[$key] = $from;
                $names[$key] = mb_strtolower($name);
            }
        }
        foreach ($modules as $moduleKey => $module) {
            foreach (array_keys((array) ($module['manifest']['role_defaults'] ?? [])) as $key) {
                if (! isset(self::ROLES[$key]) && ! isset($out[$key])) {
                    throw new \RuntimeException("role_defaults in module {$moduleKey}: no main role '{$key}' (declare it in some module's main_roles)");
                }
            }
        }

        return $out;
    }

    /**
     * a main role's default permission names: its own set (ROLES) plus what the enabled modules give it in their
     * module.json ("role_defaults": { "editor": [...], "viewer": [...] }). A product module says what each main role gets
     * of its permissions from its own folder; Core never names them. Owner and Admin hold everything ('*'), unless the
     * product sets the Admin's platform permissions (corePermissions): then those, and every permission of the product's modules.
     *
     * @return string[]|'*'
     */
    public static function defaultPermissions(string $key): array|string
    {
        $own = self::roles()[$key][2] ?? [];
        $set = isset(self::ROLES[$key]) ? self::corePermissions($key) : null;
        $products = array_filter(ModuleRegistry::enabled(), fn (array $m) => $m['tier'] === 'Custom');
        if ($set === null) {
            return $own === '*' ? '*' : array_values(array_unique(array_merge($own, self::moduleDefaults($key))));
        }

        return array_values(array_unique(array_merge($set, $own === '*' ? array_map(fn ($m) => "{$m}.*", array_keys($products)) : self::moduleDefaults($key, $products))));
    }

    /**
     * What the module manifests give one main role by default.
     *
     * @param  array<string, array>|null  $modules  ModuleRegistry entries (default: the enabled modules)
     * @return string[]
     */
    public static function moduleDefaults(string $key, ?array $modules = null): array
    {
        $out = [];
        foreach ($modules ?? ModuleRegistry::enabled() as $module) {
            foreach ((array) ($module['manifest']['role_defaults'][$key] ?? []) as $name) {
                if (is_string($name) && $name !== '') {
                    $out[] = $name;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** Creates the missing main roles (idempotent). */
    public static function ensure(): void
    {
        CurrentOrganization::instance()->outside(function () {
            foreach (self::roles() as [$name, $description]) {
                RolesModel::withoutGlobalScopes()->firstOrCreate(
                    ['name' => $name, 'organization_id' => null, 'role_type' => 'system'],
                    ['description' => $description, 'status_id' => StatusesModel::ACTIVE, 'permissions' => [], 'created_by_id' => UsersModel::SYSTEM]
                );
            }
        });
    }

    /**
     * Fills the permission sets once every module has seeded its permissions. Owner and Admin always
     * follow the full catalog (Admin: what the product sets for it, when it does); Editor and Viewer are only filled while empty, so a later edit of
     * them is not overwritten by a re-seed.
     */
    public static function syncPermissions(): void
    {
        CurrentOrganization::instance()->outside(function () {
            foreach (self::roles() as $key => [$name]) {
                $permissions = self::defaultPermissions($key);
                $role = RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('role_type', 'system')->where('name', $name)->first();
                if (! $role || ($permissions !== '*' && $key !== RolesModel::ADMIN && ! empty($role->permissions))) {
                    continue;
                }
                $role->update(['permissions' => self::permissionNames($permissions)]);
            }
            self::syncCopies();
        });
        self::stripPlatformOnly();
    }

    /**
     * Takes platform permissions away from every role but the developer's and from direct grants, for rows that
     * got them before their module became platform-only. The permission check ignores them anyway; this keeps the role
     * screens true. Bumps the permission cache when anything changed.
     */
    public static function stripPlatformOnly(): void
    {
        $changed = false;
        CurrentOrganization::instance()->outside(function () use (&$changed) {
            foreach (RolesModel::withoutGlobalScopes()->where('id', '!=', RolesModel::DEVELOPER)->get(['id', 'permissions']) as $role) {
                $kept = array_values(array_filter((array) $role->permissions, fn ($name) => ! self::isPlatformOnly((string) $name)));
                if (count($kept) !== count((array) $role->permissions)) {
                    $role->update(['permissions' => $kept]);
                    $changed = true;
                }
            }
            foreach (DB::table('user_locations')->whereNotNull('granted_permissions')->get(['id', 'granted_permissions']) as $row) {
                $granted = json_decode((string) $row->granted_permissions, true);
                if (! is_array($granted)) {
                    continue;
                }
                $kept = array_values(array_filter($granted, fn ($name) => ! self::isPlatformOnly((string) $name)));
                if (count($kept) !== count($granted)) {
                    DB::table('user_locations')->where('id', $row->id)->update(['granted_permissions' => json_encode($kept)]);
                    $changed = true;
                }
            }
        });
        if ($changed) {
            app(EffectivePermissionService::class)->bump();
        }
    }

    /**
     * Adds the permissions that are new in this seed run (a module added since the last seed, a new action) to the shared
     * main rows that already hold a set (a re-seed leaves those sets alone): Editor, Viewer and a product's main roles, each
     * gets the ones its default set lists (ROLES, main_roles and every module's role_defaults). A permission that existed
     * before the run is never added, so one taken away from a role stays away. SystemSeeder runs it after every module has
     * seeded, before syncPermissions(), whose syncCopies() then carries them to organization copies that did not remove
     * them. Bumps the permission cache when anything changed.
     *
     * @param  string[]  $names  permission names created in this run
     */
    public static function grantNewPermissions(array $names): void
    {
        if (! $names) {
            return;
        }
        $changed = false;
        CurrentOrganization::instance()->outside(function () use ($names, &$changed) {
            foreach (self::roles() as $key => [$name]) {
                $permissions = self::defaultPermissions($key);
                if ($permissions === '*') {
                    continue;
                }
                $role = RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('role_type', 'system')->where('name', $name)->first();
                if (! $role || empty($role->permissions) || $key === RolesModel::ADMIN) {
                    continue; // an empty set is filled whole, and the Admin follows its defaults, in syncPermissions()
                }
                $add = array_values(array_diff(array_intersect($names, self::permissionNames($permissions)), (array) $role->permissions));
                if ($add) {
                    $role->update(['permissions' => array_values(array_merge((array) $role->permissions, $add))]);
                    $changed = true;
                }
            }
        });
        if ($changed) {
            app(EffectivePermissionService::class)->bump();
        }
    }

    /**
     * organization copies of main roles receive new permissions. Admin copies follow the full catalog (minus what
     * the organization removed); Editor and Viewer copies gain what the shared default now holds, unless the organization
     * removed it (removed_permissions). Owner is never copied. Bumps the permission cache when anything changed.
     */
    public static function syncCopies(): void
    {
        $changed = false;
        CurrentOrganization::instance()->outside(function () use (&$changed) {
            $copies = RolesModel::withoutGlobalScopes()->whereNotNull('organization_id')->where('role_type', 'system')->get();
            foreach ($copies as $copy) {
                $key = RolesModel::keyFor((string) $copy->name);
                if ($key === RolesModel::OWNER || ! isset(self::roles()[$key])) {
                    continue;
                }
                $removed = (array) $copy->removed_permissions;
                $target = $key === RolesModel::ADMIN
                    ? self::permissionNames(self::defaultPermissions($key))
                    : (array) RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('role_type', 'system')->where('name', $copy->name)->value('permissions');
                $have = (array) $copy->permissions;
                $missing = array_values(array_diff($target, $have, $removed));
                if ($missing) {
                    $copy->update(['permissions' => array_values(array_merge($have, $missing))]);
                    $changed = true;
                }
            }
        });
        if ($changed) {
            app(EffectivePermissionService::class)->bump();
        }
    }

    /**
     * The id of a main role by key (owner, admin, editor, viewer) as the organization sees it: its own copy
     * when it has one (copied on first edit), else the shared row; null when not seeded.
     * Without an organization (and none current) it is the shared row.
     */
    public static function idFor(string $key, ?int $organizationId = null): ?int
    {
        [$name] = self::roles()[$key];
        $organizationId ??= CurrentOrganization::instance()->id();

        return CurrentOrganization::instance()->outside(function () use ($name, $organizationId) {
            $query = RolesModel::withoutGlobalScopes()->whereNull('deleted_at')->where('role_type', 'system')->where('name', $name);
            $organizationId === null
                ? $query->whereNull('organization_id')
                : $query->where(fn ($q) => $q->where('organization_id', $organizationId)->orWhereNull('organization_id'))
                    ->orderByRaw('organization_id is null');

            return $query->value('id');
        });
    }

    /** The shared default row of a main role (organization_id NULL), whatever the organization has copied. */
    public static function sharedIdFor(string $key): ?int
    {
        [$name] = self::roles()[$key];

        return CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->whereNull('deleted_at')
            ->whereNull('organization_id')->where('role_type', 'system')->where('name', $name)->value('id'));
    }

    /** A role id for a row at a location: a shared main role becomes the location's organization's copy when it has one. */
    public static function resolveForLocation(int $roleId, int $locationId): int
    {
        return CurrentOrganization::instance()->outside(function () use ($roleId, $locationId) {
            $role = RolesModel::withoutGlobalScopes()->where('id', $roleId)->first(['id', 'name', 'role_type', 'organization_id']);
            if (! $role || $role->role_type !== 'system' || $role->organization_id !== null) {
                return $roleId;
            }
            $organizationId = LocationsModel::withoutGlobalScopes()->whereKey($locationId)->value('organization_id');
            $copy = $organizationId ? RolesModel::withoutGlobalScopes()->whereNull('deleted_at')->where('role_type', 'system')
                ->where('name', $role->name)->where('organization_id', $organizationId)->value('id') : null;

            return $copy ? (int) $copy : $roleId;
        });
    }

    /** Every id (shared and copies) a main role has, for lookups across organizations. */
    public static function allIdsFor(string $key): array
    {
        [$name] = self::roles()[$key];

        return CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('role_type', 'system')->where('name', $name)->pluck('id')->all());
    }

    /**
     * Saves a permission set on a role. The first time an organization saves a shared main role, the
     * organization gets its own copy (same name and role_type, the new set) and its user_locations rows
     * move from the shared row to the copy, in one transaction; later saves edit the copy. Custom roles
     * are updated in place. Returns the row that now holds the set. The caller bumps the permission cache.
     */
    public static function saveSet(RolesModel $role, array $permissions, ?int $actorId): RolesModel
    {
        return self::saveAttributes($role, ['permissions' => $permissions], $actorId);
    }

    /**
     * Saves attributes (permissions, description) on a role with the same copy-on-write as saveSet: a shared main role
     * becomes the organization's own copy first, so one organization's edit never reaches another. Returns the row
     * that now holds them. The caller bumps the permission cache when the copy was made or permissions changed.
     */
    public static function saveAttributes(RolesModel $role, array $attributes, ?int $actorId): RolesModel
    {
        $organizationId = CurrentOrganization::instance()->id();

        return DB::transaction(function () use ($role, $attributes, $actorId, $organizationId) {
            // remember which of the shared default's permissions this organization took away, so a re-seed does not give them back.
            if ($organizationId !== null && array_key_exists('permissions', $attributes) && $role->isMain() && ! $role->isOwner()) {
                $shared = $role->organization_id === null ? (array) $role->permissions
                    : (array) RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('role_type', 'system')->where('name', $role->name)->value('permissions');
                $attributes['removed_permissions'] = array_values(array_diff($shared, $attributes['permissions']));
            }

            if (! $role->isMain() || $role->organization_id !== null || $organizationId === null) {
                $role->update($attributes + ['updated_by_id' => $actorId]);

                return $role;
            }

            $copy = RolesModel::withoutGlobalScopes()->create($attributes + [
                'name' => $role->name,
                'description' => $role->description,
                'role_type' => 'system',
                'status_id' => $role->status_id,
                'organization_id' => $organizationId,
                'permissions' => $role->permissions,
                'created_by_id' => $actorId ?? UsersModel::SYSTEM,
                'updated_by_id' => $actorId,
            ]);

            UserLocationsModel::withoutGlobalScopes()
                ->whereIn('location_id', Organizations::locationIdsIn($organizationId))
                ->where('role_id', $role->id)
                ->update(['role_id' => $copy->id]);

            return $copy;
        });
    }

    /** Permission names for prototype permission names; '*' is every permission an organization role may hold, 'Tasks.*' every one of a module. */
    public static function permissionNames(array|string $names): array
    {
        if ($names === '*') {
            return PermissionsModel::query()->whereNotIn('module', self::platformOnlyModules())->pluck('name')->all();
        }

        $actual = collect($names)->flatMap(fn ($name) => array_merge([$name], self::PERMISSION_MAP[$name] ?? []))->unique()->all();
        $whole = array_map(fn ($name) => substr($name, 0, -2), array_values(array_filter($actual, fn ($name) => str_ends_with($name, '.*'))));

        return PermissionsModel::query()->where(fn ($q) => $q->whereIn('name', $actual)->orWhereIn('module', $whole))->whereNotIn('module', self::platformOnlyModules())->pluck('name')->all();
    }
}
