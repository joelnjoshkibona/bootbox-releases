<?php

namespace App\Modules\Kernel\Access\Roles;

use App\Modules\Kernel\Access\Roles\Scopes\ShadowedMainRoleScope;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Roles Model
 *
 * Represents roles in the role-based access control (RBAC) system.
 * Manages role definitions and their relationships to permissions and users.
 *
 * Note: BaseModel extends Illuminate\Database\Eloquent\Model with guarded = []
 */
class RolesModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    /** System rows keep organization_id NULL and are shared by every organization. */
    protected static bool $sharesNullOrganizationRows = true;

    /** Main roles are copied per organization on first edit; the shared row is hidden once a copy exists. */
    protected static function booted(): void
    {
        static::addGlobalScope(new ShadowedMainRoleScope);
    }

    public const MODULE = 'Roles';

    public const TABLE = 'roles';

    public const DEVELOPER = '1';

    /** the main (system) roles of a user in an organization, by key. */
    public const OWNER = 'owner';

    public const ADMIN = 'admin';

    public const EDITOR = 'editor';

    public const VIEWER = 'viewer';

    /**
     * The key of a main role (owner, admin, editor, viewer, a product's main role; the developer role is 'developer'):
     * a product role's declared key (MainRoles::roles), else its name in lower case.
     */
    public static function keyFor(string $name): string
    {
        return MainRoles::keyByName($name);
    }

    /** The Owner role: always has every permission and cannot be edited. */
    public function isOwner(): bool
    {
        return $this->role_type === 'system' && self::keyFor((string) $this->name) === self::OWNER;
    }

    /** A main (system) role: fixed name, held as someone's main role, never in user_locations.roles. */
    public function isMain(): bool
    {
        return $this->role_type === 'system';
    }

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'permissions' => 'array',
        'removed_permissions' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Create a new factory instance for the model.
     *
     * Bug fix: without this override, Laravel's HasFactory trait guesses
     * the factory class from the model's namespace (Database\Factories\...),
     * which does not exist for this module's custom namespace — every
     * RolesModel::factory() call failed with "Class ...RolesModelFactory
     * not found" even though RolesFactory exists right alongside the model.
     */
    protected static function newFactory()
    {
        return RolesFactory::new();
    }

    /**
     * Get the user who created this role.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    /**
     * Get the user who last updated this role.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    /**
     * Get the status associated with this role.
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(
            StatusesModel::class,
            'status_id',
            'id'
        );
    }

    /**
     * Only Active roles grant anything: setting a role to Inactive switches off every permission
     * it lists, at every assignment that uses it. Used by the permission gate and the profile's
     * permission list, which must agree (InactiveRolesGrantNothingTest).
     */
    public function scopeGrantingPermissions(Builder $query): Builder
    {
        return $query->where('status_id', StatusesModel::ACTIVE);
    }

    /**
     * Check if this role lists a permission (roles.permissions holds Module.action names).
     */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }

    /**
     * Get the users directly assigned to this role via their primary
     * user_locations.role_id assignment.
     *
     * Users are linked to roles through the user_locations pivot table
     * (role_id column), not a direct column on the users table, so this
     * is expressed as a hasManyThrough rather than a simple hasMany.
     *
     * Bug fix: this relation did not previously exist even though
     * RolesDeleteCheckService and RolesDeleteService both called
     * $role->users(), which resolved to Eloquent's Model::__call()
     * forwarding to the query builder and throwing a BadMethodCallException
     * on every invocation — meaning the delete/check and delete endpoints
     * unconditionally failed with a 500/422 error for every role, even
     * ones with zero real user assignments.
     */
    public function users(): HasManyThrough
    {
        return $this->hasManyThrough(
            UsersModel::class,
            UserLocationsModel::class,
            'role_id', // Foreign key on user_locations referencing this role
            'id',      // Foreign key on users
            'id',      // Local key on roles
            'user_id'  // Local key on user_locations
        );
    }
}
