<?php

namespace App\Modules\Kernel\Places\LocationTypes\Services;

use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Platform\Services\BaseActivityListService;

class LocationTypesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return LocationTypesModel::class;
    }
}
