<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;

class NotificationSubscriptionsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    const MODULE = 'NotificationSubscriptions';

    const TABLE = 'notification_subscriptions';

    protected $table = 'notification_subscriptions';

    const SUBSCRIBER_TYPES = ['user', 'role'];

    protected $casts = [
        'channels' => 'array',
        'is_active' => 'boolean',
        'notification_action_id' => 'integer',
        'subscriber_id' => 'integer',
        'location_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Rows of this model belong to a location. The application's shared
     * location scope reads this to restrict which of them the acting user
     * may fetch — lists and single-record fetches alike.
     */
    protected static bool $locationBearing = true;

    protected $hidden = [];

    /**
     * Without this override, HasFactory guesses a factory class from the
     * default "Database\Factories\{Model}Factory" convention, which does
     * not exist for this module's custom namespace — every
     * NotificationSubscriptionsModel::factory() call would fail with
     * "Class ...NotificationSubscriptionsModelFactory not found" even
     * though NotificationSubscriptionsFactory exists right alongside the
     * model (same pattern as UsersModel/LocationTypesModel/RolesModel).
     */
    protected static function newFactory()
    {
        return NotificationSubscriptionsFactory::new();
    }

    protected static function boot(): void
    {
        parent::boot();
        Relation::morphMap([
            'user' => UsersModel::class,
            'role' => RolesModel::class,
        ]);
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(
            NotificationActionsModel::class,
            'notification_action_id'
        );
    }

    public function subscriber(): MorphTo
    {
        return $this->morphTo('subscriber', 'subscriber_type', 'subscriber_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(
            LocationsModel::class,
            'location_id'
        );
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

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForAction($query, int $actionId)
    {
        return $query->where('notification_action_id', $actionId);
    }
}
