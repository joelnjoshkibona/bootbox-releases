<?php

namespace App\Modules\Kernel\Messages\Notifications;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class NotificationsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    const MODULE = 'Notifications';

    const TABLE = 'notifications';

    protected $table = 'notifications';

    protected $casts = [
        'data' => 'array',
        'attempt_count' => 'integer',
        'recipient_user_id' => 'integer',
        'notification_action_id' => 'integer',
        'location_id' => 'integer',
        'source_id' => 'integer',
        'status_id' => 'integer',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'read_at' => 'datetime',
        'failed_at' => 'datetime',
        'bounced_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $hidden = [];

    /**
     * Create a new factory instance for the model.
     *
     * Without this override, Laravel's HasFactory trait guesses the factory
     * class from the default Database\Factories\ namespace, which does not
     * exist for this module's custom namespace — NotificationsModel::factory()
     * would fail with "Class ...NotificationsModelFactory not found" even
     * though NotificationsFactory exists right alongside the model (same
     * bug class as RolesModel/LocationTypesModel — see their newFactory()).
     */
    protected static function newFactory()
    {
        return NotificationsFactory::new();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'recipient_user_id'
        );
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(
            NotificationActionsModel::class,
            'notification_action_id'
        );
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(
            StatusesModel::class,
            'status_id'
        );
    }

    public function location(): BelongsTo
    {
        // Bug fix: LocationsModel actually lives at
        // App\Modules\Kernel\Places\Locations\LocationsModel (the
        // module directory is nested one level, same as every other Locations
        // sub-module) — the missing segment made every load('location') /
        // eager-loaded 'location' relation throw "Class ...LocationsModel not
        // found", breaking the list and view endpoints unconditionally.
        return $this->belongsTo(
            LocationsModel::class,
            'location_id'
        );
    }

    public function source(): MorphTo
    {
        return $this->morphTo('source');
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

    public function scopeUnreadForUser($query, int $userId)
    {
        return $query->where('recipient_user_id', $userId)->whereNull('read_at');
    }
}
