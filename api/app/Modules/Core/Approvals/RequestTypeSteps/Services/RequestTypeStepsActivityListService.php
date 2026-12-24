<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Services;

use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Platform\Services\BaseActivityListService;

class RequestTypeStepsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return RequestTypeStepsModel::class;
    }
}
