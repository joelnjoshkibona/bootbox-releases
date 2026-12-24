<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Platform\Services\BaseService;

/** Soft delete: the record goes to Trash, where it can be restored. */
class TasksDeleteService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? TasksModel::applyRecordScope(TasksModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        $this->refuseLockedDelete($record); // not in a locked status (approved, paid)
        $record->delete();

        return $this->ok(null, 'Record deleted successfully');
    }
}
