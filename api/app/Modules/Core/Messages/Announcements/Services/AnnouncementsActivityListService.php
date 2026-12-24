<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Platform\Services\BaseActivityListService;

class AnnouncementsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return AnnouncementsModel::class;
    }
}
