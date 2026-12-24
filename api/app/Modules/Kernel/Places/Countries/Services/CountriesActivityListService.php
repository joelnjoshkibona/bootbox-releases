<?php

namespace App\Modules\Kernel\Places\Countries\Services;

use App\Modules\Kernel\Places\Countries\CountriesModel;
use App\Platform\Services\BaseActivityListService;

class CountriesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return CountriesModel::class;
    }
}
