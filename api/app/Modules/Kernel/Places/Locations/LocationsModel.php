<?php

namespace App\Modules\Kernel\Places\Locations;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Places\LocationClosures\LocationClosuresModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * Locations Model
 *
 * Represents hierarchical location structure with closure table support.
 * Supports multi-level location hierarchies (e.g., stores -> departments -> sections).
 *
 * Note: BaseModel extends Illuminate\Database\Eloquent\Model with guarded = []
 */
class LocationsModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    public const MODULE = 'Locations';

    public const TABLE = 'locations';

    public const CLOSURE_TABLE = 'location_closures';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return LocationsFactory::new();
    }

    /**
     * Get the user who created this location.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    /**
     * Get the user who last updated this location.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    public function locationType()
    {
        return $this->belongsTo(LocationTypesModel::class, 'location_type_id');
    }

    public function status()
    {
        return $this->belongsTo(StatusesModel::class, 'status_id');
    }

    /**
     * Get parent location
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(
            self::class,
            'parent_id',
            'id'
        );
    }

    /**
     * Get direct children locations
     */
    public function children(): HasMany
    {
        return $this->hasMany(
            self::class,
            'parent_id',
            'id'
        );
    }

    /**
     * Get all ancestors via closure table
     */
    public function ancestors(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            self::CLOSURE_TABLE,
            'descendant_id',
            'ancestor_id'
        )->withPivot('depth');
    }

    /**
     * Get all descendants via closure table
     */
    public function descendants(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            self::CLOSURE_TABLE,
            'ancestor_id',
            'descendant_id'
        )->withPivot('depth');
    }

    /**
     * Get all descendant location IDs using closure table
     *
     * @param  int|null  $maxLevel  Maximum level depth relative to this location (null = all levels)
     */
    public function getDescendantIds(?int $maxLevel = null): array
    {
        $query = $this->descendants();

        if ($maxLevel !== null) {
            $query->wherePivot('depth', '<=', $maxLevel);
        }

        return $query->pluck('id')->toArray();
    }

    /**
     * Get all descendant locations using closure table
     *
     * @param  int|null  $maxLevel  Maximum level depth relative to this location (null = all levels)
     * @return Collection
     */
    public function getDescendants(?int $maxLevel = null)
    {
        $query = $this->descendants();

        if ($maxLevel !== null) {
            $query->wherePivot('depth', '<=', $maxLevel);
        }

        return $query->get();
    }

    /**
     * Check if this location can be a parent of another location
     * Prevents circular references using closure table
     */
    public function canBeParentOf(int $potentialChildId): bool
    {
        // A location cannot be its own parent
        if ($this->id === $potentialChildId) {
            return false;
        }

        // Check if potential child is an ancestor (would create circular reference)
        // If the path from potential child to this location exists in closures, it's an ancestor
        return ! LocationClosuresModel::query()
            ->where('ancestor_id', $potentialChildId)
            ->where('descendant_id', $this->id)
            ->exists();
    }

    /**
     * Boot the model to handle closure table maintenance
     */
    protected static function booted()
    {
        // a location belongs to the organization of its parent; a root IS an organization
        // (organization_id = its own id, set once the id exists) and gets a slug for /{org}.
        static::saving(function (self $location) {
            if ($location->parent_id) {
                $location->organization_id = static::withoutGlobalScope(OrganizationScope::class)
                    ->whereKey($location->parent_id)->value('organization_id');
            } elseif ($location->exists) {
                $location->organization_id = $location->id;
            } else {
                $location->organization_id = null;
            }

            if (! $location->parent_id && ! $location->slug) {
                $location->slug = static::uniqueSlug((string) $location->name);
            }
        });

        static::created(function (self $location) {
            if (! $location->parent_id) {
                $location->organization_id = $location->id;
                $location->saveQuietly();
            }
            $location->rebuildClosures();
        });

        static::updated(function (self $location) {
            if ($location->isDirty('parent_id')) {
                $location->rebuildClosures();
            }
        });

        static::deleted(function (self $location) {
            LocationClosuresModel::query()
                ->where('descendant_id', $location->id)
                ->delete();
            app(EffectivePermissionService::class)->bump();
        });

        // back from the trash: its place in the tree comes back with it, or it is under no one and closed to everyone
        static::restored(function (self $location) {
            $location->rebuildClosures();
            app(EffectivePermissionService::class)->bump();
        });
    }

    /** A slug no other organization uses: the name slugged, with -2, -3... on a clash. */
    public static function uniqueSlug(string $name): string
    {
        $base = str($name)->slug()->value() ?: 'organization';
        $slug = $base;
        for ($i = 2; static::withoutGlobalScope(OrganizationScope::class)->withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Rebuild closures for this location
     */
    public function rebuildClosures()
    {
        DB::transaction(function () {
            // 1. Remove existing closures where this location or its descendants are descendants
            // This is complex for a full sub-tree move, but for simple creation/re-parenting:
            $descendantIds = $this->getDescendantIds();
            $idsToUpdate = array_merge([$this->id], $descendantIds);

            LocationClosuresModel::query()
                ->whereIn('descendant_id', $idsToUpdate)
                ->delete();

            // 2. Insert new closures
            foreach ($idsToUpdate as $descId) {
                $descModel = ($descId === $this->id) ? $this : self::withoutGlobalScope(OrganizationScope::class)->find($descId);

                if (! $descModel) {
                    continue; // Skip if model not found
                }

                // Every node is a descendant of itself (depth 0)
                LocationClosuresModel::updateOrCreate(
                    [
                        'ancestor_id' => $descId,
                        'descendant_id' => $descId,
                    ],
                    [
                        'depth' => 0,
                    ]
                );

                // If it has a parent, link all parent's ancestors to this descendant
                $currentParentId = ($descId === $this->id) ? $this->parent_id : $descModel->parent_id;

                if ($currentParentId) {
                    $parentClosures = LocationClosuresModel::query()
                        ->where('descendant_id', $currentParentId)
                        ->get();

                    foreach ($parentClosures as $closure) {
                        // Use updateOrCreate to handle potential duplicates
                        LocationClosuresModel::updateOrCreate(
                            [
                                'ancestor_id' => $closure->ancestor_id,
                                'descendant_id' => $descId,
                            ],
                            [
                                'depth' => $closure->depth + 1,
                            ]
                        );
                    }
                }
            }
        });

        // the effective-permission cache follows location parentage.
        app(EffectivePermissionService::class)->bump();
    }
}
