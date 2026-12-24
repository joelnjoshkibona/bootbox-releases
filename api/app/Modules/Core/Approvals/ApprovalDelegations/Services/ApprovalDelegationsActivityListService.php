<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Services;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Platform\Services\BaseActivityListService;

class ApprovalDelegationsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return ApprovalDelegationsModel::class;
    }
}
