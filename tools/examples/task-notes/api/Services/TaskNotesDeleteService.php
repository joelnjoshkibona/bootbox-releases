<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Platform\Services\BaseService;

/** Soft delete: the record goes to Trash, where it can be restored. */
class TaskNotesDeleteService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? TaskNotesModel::applyRecordScope(TaskNotesModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        $this->refuseLockedDelete($record); // not in a locked status (approved, paid)
        $record->delete();

        return $this->ok(null, 'Record deleted successfully');
    }
}
