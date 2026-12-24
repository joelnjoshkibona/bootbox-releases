<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Platform\Actions\ModuleAction;
use App\Platform\Rules\UserInThisOrganization;
use Illuminate\Database\Eloquent\Model;

/** Reassign (module.json "actions.reassign"): its fields are saved on the task. Written once by the generator: this file is yours. */
class TasksReassignService extends ModuleAction
{
    public function rules(): array
    {
        return [
            'assignee_id' => ['required', 'integer', 'exists:users,id', new UserInThisOrganization],
        ];
    }

    public function handle(Model $record, array $data): void
    {
        $record->update($data);
    }
}
