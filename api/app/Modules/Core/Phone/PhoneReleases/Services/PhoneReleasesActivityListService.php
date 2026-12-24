<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Platform\Services\BaseActivityListService;

class PhoneReleasesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return PhoneReleasesModel::class;
    }
}
