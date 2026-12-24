<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Platform\Services\BaseActivityListService;

/** The record's History tab: who changed what, newest first. */
class TaskNotesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return TaskNotesModel::class;
    }
}
