<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Services\BaseActivityListService;

class LocationsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return LocationsModel::class;
    }
}
