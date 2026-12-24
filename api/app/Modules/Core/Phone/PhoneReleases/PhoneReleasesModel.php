<?php

namespace App\Modules\Core\Phone\PhoneReleases;

use App\Modules\Core\Phone\PhoneReleaseChangelogEntries\PhoneReleaseChangelogEntriesModel;
use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PhoneReleasesModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const MODULE = 'PhoneReleases';

    public const TABLE = 'phone_releases';

    protected $table = self::TABLE;

    // Mirrors the phone_release_changelog_entries.type enum -- single
    // source of truth for both Create/EditService validation and the
    // admin form's type dropdown options.
    public const CHANGELOG_ENTRY_TYPES = ['NEW', 'IMPROVED', 'FIXED', 'SECURITY', 'ISSUE'];

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'version_code' => 'integer',
        'is_active' => 'boolean',
        'is_mandatory' => 'boolean',
        'ota_number' => 'integer',
        'ota_notes' => 'array',
    ];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return PhoneReleasesFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    public function apkMedia(): BelongsTo
    {
        // Releases are platform content: their files are not scoped to the viewer's organization.
        return $this->belongsTo(
            MediaModel::class, 'apk_media_id'
        )->withoutGlobalScope(OrganizationScope::class);
    }

    public function otaMedia(): BelongsTo
    {
        return $this->belongsTo(
            MediaModel::class, 'ota_media_id'
        )->withoutGlobalScope(OrganizationScope::class);
    }

    public function hasOta(): bool
    {
        return ! empty($this->ota_media_id);
    }

    public function changelogEntries(): HasMany
    {
        return $this->hasMany(
            PhoneReleaseChangelogEntriesModel::class,
            'phone_release_id'
        )->orderBy('id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeLatestVersion($query)
    {
        return $query->orderByDesc('version_code');
    }
}
