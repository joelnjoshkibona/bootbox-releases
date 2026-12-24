<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Platform\Services\BaseActivityListService;

class NotificationActionsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return NotificationActionsModel::class;
    }
}
