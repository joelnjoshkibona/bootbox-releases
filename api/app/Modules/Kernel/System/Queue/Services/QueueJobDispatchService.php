<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Modules\Kernel\System\Queue\BaseQueueJob;
use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Platform\Support\Helpers;

/**
 * Dispatches a registered job type from the UI.
 * Uses standard Laravel dispatch — our PriorityDatabaseQueue driver handles the rest.
 */
class QueueJobDispatchService
{
    public function execute(array $data): array
    {
        $validated = validator($data, [
            'job_type_key' => 'required|string',
            'payload' => 'nullable|array',
        ])->validate();

        $jobType = QueueJobTypesModel::where('key', $validated['job_type_key'])
            ->where('is_active', true)
            ->where('is_dispatchable', true)
            ->first();

        if (! $jobType) {
            return Helpers::error(
                "Job type '{$validated['job_type_key']}' not found or not dispatchable from UI.",
                404
            );
        }

        $jobClass = $jobType->job_class;

        if (! class_exists($jobClass)) {
            return Helpers::error("Job class '{$jobClass}' does not exist.", 500);
        }

        $job = new $jobClass($validated['payload'] ?? []);

        if (! $job instanceof BaseQueueJob) {
            return Helpers::error("Job class '{$jobClass}' must extend BaseQueueJob.", 500);
        }

        // Standard dispatch — goes through our PriorityDatabaseQueue driver
        $jobClass::dispatch($validated['payload'] ?? []);

        return Helpers::success([
            'status' => 'PENDING',
        ], 'Job dispatched successfully');
    }
}
