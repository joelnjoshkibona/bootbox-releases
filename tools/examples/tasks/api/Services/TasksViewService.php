<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Platform\Services\BaseService;

class TasksViewService extends BaseService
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
            'assignee:id,uuid,name',
            'location:id,uuid,name',
        ];
        $record = ($params['query'] ?? TasksModel::applyRecordScope(TasksModel::query()))->with($with)->where('uuid', $params['uuid'])->firstOrFail();

        return $this->ok($record, 'Record fetched successfully');
    }
}
