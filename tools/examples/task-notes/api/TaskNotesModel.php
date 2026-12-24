<?php

namespace App\Modules\Custom\Work\TaskNotes;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use App\Platform\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One Task note. Scoped to the request's organization (BelongsToOrganization); takes validated data only; versioned for sync. */
class TaskNotesModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, HasVersion, SoftDeletes;

    public const MODULE = 'TaskNotes';

    public const TABLE = 'task_notes';

    /** Its records are named by title: what its pickers, related links and search show. */
    public const SELECT_LABEL = 'title';

    protected $table = self::TABLE;

    protected $casts = ['created_at' => 'datetime', 'updated_at' => 'datetime'];

    protected static function newFactory(): TaskNotesFactory
    {
        return TaskNotesFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'created_by_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'updated_by_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(TasksModel::class, 'task_id');
    }
}
