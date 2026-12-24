<?php

namespace App\Modules\Kernel\Content\Menus;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenusModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const MODULE = 'Menus';

    public const TABLE = 'menus';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'permission' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return MenusFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id', 'id')->orderBy('position');
    }

    /**
     * True when $candidateParentId would make this entry its own ancestor
     * (self-parenting, or parenting one of its own descendants). Used by
     * the Create/Edit/Reorder services to reject a cyclic move before it's
     * persisted -- a plain adjacency-list tree has no other cycle guard.
     */
    public function wouldCreateCycle(?int $candidateParentId): bool
    {
        if ($candidateParentId === null) {
            return false;
        }
        if ($candidateParentId === $this->id) {
            return true;
        }

        $descendantIds = $this->getDescendantIds();

        return in_array($candidateParentId, $descendantIds, true);
    }

    /** All descendant ids at any depth, via a breadth-first walk (the tree is shallow in practice). */
    public function getDescendantIds(): array
    {
        $ids = [];
        $frontier = [$this->id];

        while (! empty($frontier)) {
            $childIds = self::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            if (empty($childIds)) {
                break;
            }
            $ids = array_merge($ids, $childIds);
            $frontier = $childIds;
        }

        return $ids;
    }
}
