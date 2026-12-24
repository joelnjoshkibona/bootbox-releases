<?php

namespace App\Modules\Kernel\Messages\Notifications;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/** one approval notification to one user on one channel: sent, skipped (skip_reason) or held (release_at). */
class NotificationDeliveriesModel extends BaseModel
{
    use BelongsToOrganization, SoftDeletes;

    public const TABLE = 'notification_deliveries';

    protected $table = self::TABLE;

    public const STATUS_SENT = 'sent';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_HELD = 'held';

    public const STATUS_FAILED = 'failed';

    protected $casts = [
        'step_no' => 'integer',
        'release_at' => 'datetime',
        'sent_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }
}
