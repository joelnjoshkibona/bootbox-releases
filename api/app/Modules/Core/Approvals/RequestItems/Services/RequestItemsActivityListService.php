<?php

namespace App\Modules\Core\Approvals\RequestItems\Services;

use App\Modules\Core\Approvals\RequestItems\RequestItemsModel;
use App\Platform\Services\BaseActivityListService;

class RequestItemsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return RequestItemsModel::class;
    }
}
