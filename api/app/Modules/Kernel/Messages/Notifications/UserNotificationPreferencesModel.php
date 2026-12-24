<?php

namespace App\Modules\Kernel\Messages\Notifications;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/** a user's opt-out of email, SMS or push for approvals in one organization (in-app can't be turned off). */
class UserNotificationPreferencesModel extends BaseModel
{
    use BelongsToOrganization, SoftDeletes;

    public const TABLE = 'user_notification_preferences';

    protected $table = self::TABLE;

    public const CATEGORY_APPROVALS = 'approvals';

    protected $casts = [
        'enabled' => 'boolean',
    ];
}
