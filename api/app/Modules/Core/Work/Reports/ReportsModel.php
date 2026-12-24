<?php

namespace App\Modules\Core\Work\Reports;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReportsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const MODULE = 'Reports';

    public const TABLE = 'reports';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'params' => 'array',
        'result' => 'array',
        'finished_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /** The run's number, as its page and lists show it: JOB-0041 (four digits, more once there are more runs). */
    public function number(): string
    {
        return 'JOB-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return ReportsFactory::new();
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

    public function media(): BelongsTo
    {
        return $this->belongsTo(
            MediaModel::class, 'media_id'
        );
    }

    public function requestedBy()
    {
        return $this->belongsTo(UsersModel::class, 'requested_by_id');
    }
}
