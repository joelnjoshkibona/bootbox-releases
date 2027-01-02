<?php

namespace Tests\Support\SyncProbe;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Platform\Models\BaseModel;
use App\Platform\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A syncable module for the sync tests: notes with a name, an optional location and an optional note they point at. */
class ProbeNotesModel extends BaseModel
{
    use BelongsToOrganization, HasVersion, SoftDeletes;

    protected $table = 'probe_notes';

    protected static bool $locationBearing = true;

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }
}
