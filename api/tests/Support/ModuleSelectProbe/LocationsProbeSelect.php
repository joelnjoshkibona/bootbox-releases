<?php

namespace Tests\Support\ModuleSelectProbe;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Http\ModuleSelect;
use Illuminate\Database\Eloquent\Builder;

/** A ModuleSelect whose label is not the `name` column: the code, with the type's name (a join) as the second line. */
class LocationsProbeSelect implements ModuleSelect
{
    public function query(string $search): Builder
    {
        $query = LocationsModel::query()
            ->join('location_types', 'location_types.id', '=', 'locations.location_type_id')
            ->select(['locations.*', 'locations.code as name', 'location_types.name as sub']);
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('locations.code', 'like', "%{$search}%")->orWhere('location_types.name', 'like', "%{$search}%"));
        }

        return $query;
    }
}
