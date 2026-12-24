<?php

namespace App\Local\Modules;

use App\Local\LocalModule;

/**
 * TaskNotes on the phone: the rules a save must pass here, the same as the API's generated services start with.
 * In sync mode the server checks the change again when it arrives; keep the two alike.
 */
class TaskNotes implements LocalModule
{
    /** The column a record is named by: the Sync page names a waiting change by it. */
    public const LABEL = 'title';

    public function rules(string $op): array
    {
        return [
            'title' => [$op === 'create' ? 'required' : 'sometimes', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:5000'],
            'task_id' => [$op === 'create' ? 'required' : 'sometimes'],
        ];
    }

    public function saving(array $record, string $op): array
    {
        return $record;
    }
}
