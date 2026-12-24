<?php

namespace App\Modules\Core\Phone\PhoneReleaseChangelogEntries;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PhoneReleaseChangelogEntriesModel extends BaseModel
{
    use SoftDeletes;

    public const MODULE = 'PhoneReleaseChangelogEntries';

    public const TABLE = 'phone_release_changelog_entries';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    public function phoneRelease(): BelongsTo
    {
        return $this->belongsTo(PhoneReleasesModel::class, 'phone_release_id');
    }
}
