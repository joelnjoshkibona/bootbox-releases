<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Platform\Rules\UniqueTogether;
use App\Platform\Services\BaseService;

/** Only the keys these rules name reach the model. */
class TaskNotesCreateService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [
            'title' => ['required', 'string', 'max:160', new UniqueTogether('task_notes', ['task_id', 'title'], $data)],
            'body' => ['nullable', 'string', 'max:5000'],
            'task_id' => ['required', 'integer', 'exists_in_org:tasks,id', new UniqueTogether('task_notes', ['task_id', 'title'], $data)],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        [$valid, $lines] = $this->splitDocumentLines(TaskNotesModel::class, $valid); // none unless the model has lines
        $record = TaskNotesModel::query()->create($valid + ['created_by_id' => $this->user()]);
        $this->saveDocumentLines($record, $lines);

        return $this->ok($record->fresh(), 'Record created successfully', 201);
    }
}
