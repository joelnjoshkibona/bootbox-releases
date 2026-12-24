<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Rules\UserInThisOrganization;
use App\Platform\Services\BaseService;

class TasksEditService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        $id = TasksModel::applyRecordScope(TasksModel::query())->where('uuid', $params['uuid'] ?? '')->value('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:200', "unique_in_org:tasks,name,{$id}"],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'task_status_id' => ['sometimes', 'required', 'integer', 'exists_in_org:task_statuses,id'], // a status from the organization's own table
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id', new UserInThisOrganization],
            'photo' => ['sometimes', 'nullable', 'string', 'exists_in_org:media,uuid'], // a file in the Media library, by its uuid
            'location_id' => ['sometimes', 'required', 'integer', 'exists_in_org:locations,id', new AccessibleLocation],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? TasksModel::applyRecordScope(TasksModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        unset($valid['uuid'], $valid['query']); // route params, not columns
        $this->refuseLockedEdit($record); // not in a locked status (approved, paid)
        [$valid, $lines] = $this->splitDocumentLines(TasksModel::class, $valid); // none unless the model has lines
        $this->saveDocumentLines($record, $lines); // before the header: its lock is the status it had
        $record->update($valid + ['updated_by_id' => $this->user()]);

        return $this->ok($record->fresh(), 'Record updated successfully');
    }
}
