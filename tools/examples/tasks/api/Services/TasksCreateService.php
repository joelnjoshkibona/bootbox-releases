<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Rules\UserInThisOrganization;
use App\Platform\Services\BaseService;

/** Only the keys these rules name reach the model. */
class TasksCreateService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [
            'name' => ['required', 'string', 'max:200', 'unique_in_org:tasks,name'],
            'description' => ['nullable', 'string', 'max:5000'],
            'task_status_id' => ['nullable', 'integer', 'exists_in_org:task_statuses,id'], // absent on create = the first status
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id', new UserInThisOrganization],
            'photo' => ['nullable', 'string', 'exists_in_org:media,uuid'], // a file in the Media library, by its uuid
            'location_id' => ['required', 'integer', 'exists_in_org:locations,id', new AccessibleLocation],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        [$valid, $lines] = $this->splitDocumentLines(TasksModel::class, $valid); // none unless the model has lines
        $record = TasksModel::query()->create($valid + ['created_by_id' => $this->user()]);
        $this->saveDocumentLines($record, $lines);

        return $this->ok($record->fresh(), 'Record created successfully', 201);
    }
}
