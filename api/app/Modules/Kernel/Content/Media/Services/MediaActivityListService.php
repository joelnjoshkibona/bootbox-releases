<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Services\BaseActivityListService;

class MediaActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return MediaModel::class;
    }
}
