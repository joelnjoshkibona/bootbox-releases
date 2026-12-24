<?php

namespace App\Modules\Kernel\Users\UserLocations\Services;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Services\BaseActivityListService;

class UserLocationsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return UserLocationsModel::class;
    }
}
