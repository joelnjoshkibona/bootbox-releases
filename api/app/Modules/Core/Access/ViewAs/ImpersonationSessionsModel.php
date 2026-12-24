<?php

namespace App\Modules\Core\Access\ViewAs;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One "View as" session: who looked, at whom or which role, where, when, on which token. */
class ImpersonationSessionsModel extends BaseModel
{
    use BelongsToOrganization;

    public const MODULE = 'ImpersonationSessions';

    public const TABLE = 'impersonation_sessions';

    public const MODE_USER = 'user';

    public const MODE_ROLE = 'role';

    protected $table = self::TABLE;

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'admin_user_id');
    }

    public function viewedUser(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'viewed_user_id');
    }

    public function viewedRole(): BelongsTo
    {
        return $this->belongsTo(RolesModel::class, 'viewed_role_id')->withoutGlobalScopes();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(LocationsModel::class, 'location_id')->withoutGlobalScopes();
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }
}
