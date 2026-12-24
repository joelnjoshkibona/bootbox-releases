<?php

namespace App\Modules\Kernel\Messages\NotificationActions;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * NotificationActionsModel
 *
 * Represents a discrete event/action that can trigger notifications.
 * E.g. user.registered, password.reset, user.login
 * Each action can have multiple channel mappings.
 */
class NotificationActionsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    const MODULE = 'NotificationActions';

    const TABLE = 'notification_actions';

    protected $table = 'notification_actions';

    protected $casts = [
        'is_active' => 'boolean',
        'is_subscribable' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $hidden = [];

    protected static function newFactory()
    {
        return NotificationActionsFactory::new();
    }

    /**
     * Get all channel mappings configured for this action.
     */
    public function mappings(): HasMany
    {
        return $this->hasMany(
            NotificationMappingsModel::class,
            'notification_action_id',
            'id'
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
     * Scope: Only active actions.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: Filter by module.
     */
    public function scopeForModule($query, string $module)
    {
        return $query->where('module', $module);
    }
}
