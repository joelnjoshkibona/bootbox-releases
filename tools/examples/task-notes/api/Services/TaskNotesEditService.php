<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Platform\Rules\UniqueTogether;
use App\Platform\Services\BaseService;

class TaskNotesEditService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        $id = TaskNotesModel::applyRecordScope(TaskNotesModel::query())->where('uuid', $params['uuid'] ?? '')->value('id');

        return [
            'title' => ['sometimes', 'required', 'string', 'max:160', new UniqueTogether('task_notes', ['task_id', 'title'], $data, $id)],
            'body' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'task_id' => ['sometimes', 'required', 'integer', 'exists_in_org:tasks,id', new UniqueTogether('task_notes', ['task_id', 'title'], $data, $id)],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? TaskNotesModel::applyRecordScope(TaskNotesModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        unset($valid['uuid'], $valid['query']); // route params, not columns
        $this->refuseLockedEdit($record); // not in a locked status (approved, paid)
        [$valid, $lines] = $this->splitDocumentLines(TaskNotesModel::class, $valid); // none unless the model has lines
        $this->saveDocumentLines($record, $lines); // before the header: its lock is the status it had
        $record->update($valid + ['updated_by_id' => $this->user()]);

        return $this->ok($record->fresh(), 'Record updated successfully');
    }
}
