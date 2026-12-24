<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Modules\Kernel\System\Queue\QueueJobLogsModel;
use App\Modules\Kernel\System\Queue\QueueJobRunsModel;
use App\Modules\Kernel\System\Queue\QueueRunRowModel;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

/** GET /queue-manager/runs/{uuid}/view (QueueManager.view): one run, live or finished, found by its tracking uuid. */
class QueueJobRunsViewService
{
    public function execute(array $params): array
    {
        $uuid = (string) $params['uuid'];
        // The two tables have separate id sequences, so the uuid is the identity. A live run is looked up first; the archive keeps the uuid.
        $run = QueueJobRunsModel::with('jobType')->where('uuid', $uuid)->first()
            ?? QueueJobLogsModel::with('jobType')->where('uuid', $uuid)->first();

        if (! $run) {
            return Helpers::error(__('messages.queue_job_not_found'), 404);
        }

        $row = QueueRunRowModel::history()->with('jobType')->where('uuid', $uuid)->first();
        $dispatcher = $run->dispatched_by_id ? DB::table('users')->where('id', $run->dispatched_by_id)->first(['uuid', 'name']) : null;

        return Helpers::success([
            ...QueueRunPresenter::row($row),
            'error_message' => $run->error_message,
            'error_trace' => $run->error_trace,
            'payload' => $this->asObject($run->payload),
            'result' => $this->asObject($run->result),
            'priority' => $run->priority,
            'reference_type' => $run->reference_type,
            'reference_id' => $run->reference_id,
            'dispatched_by' => $dispatcher ? ['uuid' => $dispatcher->uuid, 'name' => $dispatcher->name] : null,
        ], __('messages.job_run_fetched'));
    }

    /** A stored JSON object as an object (an empty one would serialize as a list); null when nothing was stored. */
    private function asObject(mixed $value): array|object|null
    {
        return $value === [] ? (object) [] : $value;
    }
}
