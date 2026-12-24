<?php

namespace App\Modules\Core\Places\Wards\Services;

use App\Modules\Core\Places\Wards\WardsModel;
use App\Platform\Services\BaseActivityListService;

class WardsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return WardsModel::class;
    }
}
