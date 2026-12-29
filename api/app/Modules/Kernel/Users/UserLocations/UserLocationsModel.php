<?php

namespace App\Modules\Kernel\Users\UserLocations;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * UserLocations Model
 *
 * Represents user-location assignments (which locations a user can access).
 * Uses UUID for primary key to avoid exposing sequential IDs.
 *
 * Note: BaseModel extends Illuminate\Database\Eloquent\Model with guarded = []
 */
class UserLocationsModel extends BaseModel
{
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * Main roles are copied per organization on first edit: a row saved with the shared row of a main role in an
     * organization that has its own copy takes the copy, so nobody is left on the stale shared set.
     */
    protected static function booted(): void
    {
        static::saving(function (self $row) {
            if (! $row->role_id || ! $row->isDirty('role_id') || ! $row->location_id) {
                return;
            }
            $row->role_id = MainRoles::resolveForLocation((int) $row->role_id, (int) $row->location_id);
        });
        // One row per user and location, a removed one included: adding the user there again takes the removed row's place,
        // so none of the rights they had then come back.
        static::saving(function (self $row) {
            if ($row->isDirty(['user_id', 'location_id']) && $row->deleted_at === null) {
                self::withoutGlobalScopes()->whereNotNull('deleted_at')->where('user_id', $row->user_id)->where('location_id', $row->location_id)
                    ->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->forceDelete();
            }
        });
    }

    public const MODULE = 'UserLocations';

    public const TABLE = 'user_locations';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = [
        'is_primary' => 'boolean',
        'roles' => 'array',
        'granted_permissions' => 'array',
        'denied_permissions' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Rows of this model belong to a location. The application's shared
     * location scope reads this to restrict which of them the acting user
     * may fetch — lists and single-record fetches alike.
     */
    protected static bool $locationBearing = true;

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return UserLocationsFactory::new();
    }

    /**
     * Get the user who created this user-location assignment.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    /**
     * Get the user who last updated this user-location assignment.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    /**
     * Get the assigned user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'user_id',
            'id'
        );
    }

    /**
     * Get the assigned location.
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(
            LocationsModel::class,
            'location_id',
            'id'
        );
    }

    /**
     * Get the primary role for this user-location assignment. role_id has no
     * real DB FK constraint (see the create_user_locations_table migration —
     * a plain unsignedBigInteger), but is genuinely a foreign key into
     * `roles`; UserLocationsViewService/UserLocationsListService both
     * eager-load this relation to display the role's name (matching the
     * user()/location() FK display convention), so it must exist here even
     * though it's not auto-derived. Extra role ids beyond this primary one
     * live in the 'roles' JSON column — see getAllRoleIds().
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(
            RolesModel::class,
            'role_id',
            'id'
        );
    }

    /**
     * Get all role IDs for this user-location (primary + extras).
     * Returns all unique role IDs as a flat int array.
     */
    public function getAllRoleIds(): array
    {
        return array_values(array_unique(array_merge([(int) $this->role_id], $this->roles ?? [])));
    }

    /**
     * Check if a permission is explicitly granted at this location.
     */
    public function hasGrantedPermission(string $permission): bool
    {
        return in_array($permission, $this->granted_permissions ?? [], true);
    }

    /**
     * Check if a permission is explicitly denied at this location.
     */
    public function hasDeniedPermission(string $permission): bool
    {
        return in_array($permission, $this->denied_permissions ?? [], true);
    }
}
