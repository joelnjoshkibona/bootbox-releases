<?php

namespace App\Modules\Core\Approvals\RequestTypes\Services;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Platform\Services\BaseActivityListService;

class RequestTypesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return RequestTypesModel::class;
    }
}
