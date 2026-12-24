<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Platform\Actions\ModuleAction;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;

/** Close (module.json "actions.close"): the task moves to Done. Written once by the generator: this file is yours. */
class TasksCloseService extends ModuleAction
{
    public function handle(Model $record, array $data): void
    {
        if ($record->statusCode() === 'done') {
            throw new ApplicationException('This task is already Done.');
        }
        $record->update([$record::statusColumn() => app(WorkflowStatuses::class)->id('task', 'done')]);
    }
}
