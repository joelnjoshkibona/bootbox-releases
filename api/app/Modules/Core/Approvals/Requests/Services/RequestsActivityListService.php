<?php

namespace App\Modules\Core\Approvals\Requests\Services;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Platform\Services\BaseActivityListService;

class RequestsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return RequestsModel::class;
    }
}
