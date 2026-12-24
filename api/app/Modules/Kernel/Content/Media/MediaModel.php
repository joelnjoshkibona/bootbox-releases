<?php

namespace App\Modules\Kernel\Content\Media;

use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Media Model
 *
 * Represents media/file storage records for documents and attachments.
 * Follows the standard model pattern with HasFactory and SoftDeletes traits.
 *
 * Note: BaseModel extends Illuminate\Database\Eloquent\Model with guarded = []
 */
class MediaModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    public const MODULE = 'Media';

    public const TABLE = 'media';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'size' => 'integer',
        'sha256' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * a file belongs to an organization. BelongsToOrganization takes the request's one; a
     * queue job or console command has none, so fall back to the uploader's primary organization.
     */
    protected static function booted(): void
    {
        static::creating(function (self $media) {
            if ($media->organization_id === null && $media->created_by_id) {
                $uploader = UsersModel::query()->find($media->created_by_id);
                $media->organization_id = $uploader ? Organizations::defaultFor($uploader)?->id : null;
            }
        });
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return MediaFactory::new();
    }

    /**
     * Get the user who created this media file.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    /**
     * Get the user who last updated this media file.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    /**
     * The disk a new file is written to: the organization's Default disk setting, else the product's
     * config('filesystems.media_disk') (MEDIA_DISK: s3, or any disk in config/filesystems.php), else local. Never the
     * public disk: a file is served only through Media's own checks.
     */
    public static function diskForNew(): string
    {
        $disks = (array) config('filesystems.disks', []);
        foreach ([SettingsModel::getSetting('default_disk'), config('filesystems.media_disk')] as $disk) {
            if (is_string($disk) && $disk !== '' && $disk !== 'public' && isset($disks[$disk])) {
                return $disk;
            }
        }

        return 'local';
    }

    /** The disk this file is on. */
    public function storage(): Filesystem
    {
        return Storage::disk($this->disk ?? 'local');
    }

    /** Whether the file is on this server's own disk (served from its path), or elsewhere (served through the disk). */
    public function isLocal(): bool
    {
        return config('filesystems.disks.'.($this->disk ?? 'local').'.driver') === 'local';
    }

    /** @return resource|null the file's contents, read as a stream wherever it is kept */
    public function readStream()
    {
        return $this->storage()->readStream($this->file_path);
    }

    /**
     * The file's path on this server's own disk (isLocal()); a file kept elsewhere has none: read it with readStream().
     */
    public function getFullPath(): string
    {
        return Storage::disk($this->disk ?? 'local')->path($this->file_path);
    }

    /**
     * Check if file exists
     */
    public function fileExists(): bool
    {
        return Storage::disk($this->disk ?? 'local')->exists($this->file_path);
    }
}
