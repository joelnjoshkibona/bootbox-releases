<?php

namespace App\Modules\Core\Places\Wards;

use App\Platform\Http\ModuleSelect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** A ward is known by its region and district too: "Arusha-Arusha City-Kati". module.json "select". */
class WardsSelect implements ModuleSelect
{
    public function query(string $search): Builder
    {
        // SQLite before 3.44 has no CONCAT(); || is the portable spelling there (MySQL reads || as OR).
        $label = DB::connection()->getDriverName() === 'sqlite'
            ? "(region || '-' || district || '-' || name)"
            : "(CONCAT(region,'-',district,'-',name))";
        $query = WardsModel::query()->select(['id', 'region_id', 'district_id', DB::raw("{$label} as name")]);

        if ($search !== '') {
            $query->where(DB::raw($label), 'like', "%{$search}%");
        }

        return $query;
    }
}
