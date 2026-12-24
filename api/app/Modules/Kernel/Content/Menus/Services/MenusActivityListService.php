<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Services\BaseActivityListService;

class MenusActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return MenusModel::class;
    }
}
