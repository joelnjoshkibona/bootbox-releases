<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Platform\Services\BaseActivityListService;

class ReportsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return ReportsModel::class;
    }
}
