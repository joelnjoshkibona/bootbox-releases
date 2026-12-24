<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Services;

use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Platform\Services\BaseActivityListService;

class NotificationSubscriptionsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return NotificationSubscriptionsModel::class;
    }
}
