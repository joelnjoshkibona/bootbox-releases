<?php

namespace App\Modules\Kernel\Messages\NotificationMappings;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * NotificationMappingsModel
 *
 * Maps a notification action to a mailable class and channel.
 * Enforces one mailable per action per channel (unique constraint on
 * notification_action_id + channel).
 * When an action fires, all active mappings are resolved to create
 * dispatch records.
 */
class NotificationMappingsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    const MODULE = 'NotificationMappings';

    const TABLE = 'notification_mappings';

    protected $table = 'notification_mappings';

    protected $casts = [
        'is_active' => 'boolean',
        'notification_action_id' => 'integer',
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
        return NotificationMappingsFactory::new();
    }

    /**
     * Get the notification action this mapping belongs to.
     */
    public function action(): BelongsTo
    {
        return $this->belongsTo(
            NotificationActionsModel::class,
            'notification_action_id'
        );
    }

    /**
     * Get the user who created this record.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'created_by_id'
        );
    }

    /**
     * Get the user who last updated this record.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'updated_by_id'
        );
    }

    /**
     * Scope: Only active mappings.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
