<?php

namespace App\Modules\Custom\Work\Tasks;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\WorkflowStatuses\HasWorkflowStatus;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use App\Platform\Models\Concerns\HasMediaColumns;
use App\Platform\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One Task. Belongs to one location in the request's organization: lists and records follow the locations a user reaches; takes validated data only; versioned for sync. */
class TasksModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, HasVersion, SoftDeletes;
    use HasMediaColumns, HasWorkflowStatus;

    /** Rows belong to a location: the list and every by-uuid read follow the user's reach. */
    protected static bool $locationBearing = true;

    public const MODULE = 'Tasks';

    public const TABLE = 'tasks';

    /** its status is the task workflow's (task_statuses); code compares the code, never the label. */
    public const WORKFLOW = 'task';

    /** files in the Media library, stored as <name>_media_id and sent as the media's uuid. */
    public const MEDIA = ['photo' => 'image'];

    protected $table = self::TABLE;

    protected $casts = ['created_at' => 'datetime', 'updated_at' => 'datetime', 'due_date' => 'date:Y-m-d'];

    protected static function newFactory(): TasksFactory
    {
        return TasksFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'created_by_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'updated_by_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'assignee_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(LocationsModel::class, 'location_id');
    }
}
