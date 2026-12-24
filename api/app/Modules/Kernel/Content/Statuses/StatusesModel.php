<?php

namespace App\Modules\Kernel\Content\Statuses;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StatusesModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const MODULE = 'Statuses';

    public const TABLE = 'statuses';

    // ID-based constants for backward compatibility (match seeded IDs 1–3)
    public const ACTIVE = '1';

    public const PENDING = '2';

    public const INACTIVE = '3';

    protected $table = self::TABLE;

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $hidden = [];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return StatusesFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'created_by_id'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'updated_by_id'
        );
    }
}
