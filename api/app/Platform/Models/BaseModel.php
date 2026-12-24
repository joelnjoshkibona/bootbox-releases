<?php

namespace App\Platform\Models;

use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\System\Logs\Traits\HasHistory;
use App\Platform\Models\Concerns\JournalsActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class BaseModel extends Model
{
    use HasHistory, JournalsActions;

    protected $guarded = [];

    /**
     * Rows of this model belong to a location. Generated models (engine
     * v3.5.16+) redeclare this as true when the table has location_id;
     * hand-maintained models declare it by hand.
     * Kernel/Places/Locations/Tests/LocationBearingDeclarationTest.php keeps the
     * two in step.
     */
    protected static bool $locationBearing = false;

    public static function isLocationBearing(): bool
    {
        return static::$locationBearing;
    }

    /** Called by generated view/edit/delete/deleteCheck services (engine record-scope seam). */
    public static function applyRecordScope(Builder $query): Builder
    {
        return app(LocationContextService::class)->applyRecordScope($query);
    }
}
