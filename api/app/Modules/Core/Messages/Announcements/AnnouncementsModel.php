<?php

namespace App\Modules\Core\Messages\Announcements;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AnnouncementsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    const MODULE = 'Announcements';

    const TABLE = 'announcements';

    protected $table = 'announcements';

    const STATUSES = ['draft', 'scheduled', 'sent', 'failed'];

    const CHANNELS = ['email', 'sms', 'inapp', 'push'];

    protected $casts = [
        'template_data' => 'array',
        'recipients' => 'array',
        'channels' => 'array',
        'csv_media_id' => 'integer',
        'csv_skipped_media_id' => 'integer',
        'csv_total_rows' => 'integer',
        'csv_skipped_count' => 'integer',
        'created_by_id' => 'integer',
        'updated_by_id' => 'integer',
        'is_recurring' => 'boolean',
        'scheduled_at' => 'datetime',
        'next_run_at' => 'datetime',
        'sent_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Without this override, Laravel's HasFactory trait guesses the factory
     * class from the model's namespace (Database\Factories\AnnouncementsModelFactory),
     * which does not exist for this module's custom namespace — mirrors the
     * same fix already applied on UsersModel/LocationTypesModel/MediaModel.
     */
    protected static function newFactory()
    {
        return AnnouncementsFactory::new();
    }

    public function csvMedia(): BelongsTo
    {
        return $this->belongsTo(
            MediaModel::class,
            'csv_media_id'
        );
    }

    public function csvSkippedMedia(): BelongsTo
    {
        return $this->belongsTo(
            MediaModel::class,
            'csv_skipped_media_id'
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

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isScheduled(): bool
    {
        return $this->status === 'scheduled';
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', 'scheduled');
    }
}
