<?php

namespace App\Modules\Kernel\Access\Permissions\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Platform\Services\BaseActivityListService;

class PermissionsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return PermissionsModel::class;
    }
}
