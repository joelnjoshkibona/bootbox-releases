<?php

namespace App\Local\Modules;

use App\Local\LocalModule;

/**
 * Tasks on the phone: the rules a save must pass here, the same as the API's generated services start with.
 * In sync mode the server checks the change again when it arrives; keep the two alike.
 */
class Tasks implements LocalModule
{
    /** The column a record is named by: the Sync page names a waiting change by it. */
    public const LABEL = 'name';

    public function rules(string $op): array
    {
        return [
            'name' => [$op === 'create' ? 'required' : 'sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'task_status_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable'],
            'photo' => ['nullable', 'string'],
            'location_id' => ['nullable', 'integer'], // a phone with no server has no locations; the server requires it on sync
        ];
    }

    public function saving(array $record, string $op): array
    {
        return $record;
    }
}
