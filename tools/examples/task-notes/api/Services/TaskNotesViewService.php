<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Platform\Services\BaseService;

class TaskNotesViewService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [];
    }

    protected function process(array $valid, array $params): array
    {
        $with = [
            'creator:id,uuid,name',
            'updater:id,uuid,name',
            'task:id,uuid,name',
        ];
        $record = ($params['query'] ?? TaskNotesModel::applyRecordScope(TaskNotesModel::query()))->with($with)->where('uuid', $params['uuid'])->firstOrFail();

        return $this->ok($record, 'Record fetched successfully');
    }
}
