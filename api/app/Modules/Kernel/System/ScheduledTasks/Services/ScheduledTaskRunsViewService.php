<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Platform\Support\Helpers;

/** GET /scheduled-tasks/runs/{id}/view (ScheduledTasks.view): one run, with its full output and error. The table is a single one, so the id is the identity. */
class ScheduledTaskRunsViewService
{
    public function execute(array $params): array
    {
        $run = ScheduledTaskRunsModel::find($params['id']);

        if (! $run) {
            return Helpers::error(__('messages.not_found', ['resource' => 'Record']), 404);
        }

        $title = ScheduledRunSources::title((string) $run->task_type, $run->reference_id ? (int) $run->reference_id : null);

        return Helpers::success([
            ...ScheduledTaskRunPresenter::row($run, $title),
            'error_message' => $run->error_message,
            'output' => $run->output,
            'reference_id' => $run->reference_id,
            'created_at' => $run->created_at?->toIso8601String(),
        ], 'Scheduled task run fetched successfully');
    }
}
