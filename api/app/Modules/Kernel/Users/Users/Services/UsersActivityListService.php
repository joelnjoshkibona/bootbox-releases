<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseActivityListService;

class UsersActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return UsersModel::class;
    }
}
