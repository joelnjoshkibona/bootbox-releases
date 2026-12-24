<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Platform\Services\BaseActivityListService;

/** The record's History tab: who changed what, newest first. */
class TasksActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return TasksModel::class;
    }
}
