<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

/**
 * What the Delete dialog asks first (GET /task-notes/{uuid}/delete/check). The base Controller runs it before every
 * delete too, so the API refuses exactly what the dialog refuses. Add a relationship for each record that still needs
 * this one: {name, count, label, message}; any relationship makes can_delete false.
 */
class TaskNotesDeleteCheckService
{
    public function execute(array $params): array
    {
        try {
            $record = ($params['query'] ?? TaskNotesModel::applyRecordScope(TaskNotesModel::query()))->where('uuid', $params['uuid'] ?? '')->first() ?? throw new ApplicationException('Record not found');
            $relationships = [];

            return Helpers::success(['record' => $record->toArray(), 'relationships' => $relationships, 'can_delete' => $relationships === []], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        }
    }
}
