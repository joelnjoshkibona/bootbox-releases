<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Services;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Platform\Services\BaseActivityListService;

class NotificationMappingsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return NotificationMappingsModel::class;
    }
}
