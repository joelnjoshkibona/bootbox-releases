<?php

namespace App\Modules\Kernel\Content\Statuses\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Platform\Services\BaseActivityListService;

class StatusesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return StatusesModel::class;
    }
}
