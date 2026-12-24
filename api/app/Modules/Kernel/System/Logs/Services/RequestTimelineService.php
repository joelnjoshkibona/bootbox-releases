<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\Queue\QueueJobLogsModel;
use App\Modules\Kernel\System\Queue\QueueJobRunsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

class RequestTimelineService
{
    /**
     * System fields to exclude from change diff display
     * Matches BaseActivityListService::EXCLUDED_FIELDS
     */
    private const EXCLUDED_FIELDS = [
        'id', 'uuid', 'created_at', 'updated_at', 'deleted_at',
        'created_by_id', 'updated_by_id',
    ];

    public function execute(array $params): array
    {
        try {
            $requestId = $params['request_id'] ?? null;

            if (! $requestId) {
                throw new \Exception('Request ID is required', 422);
            }

            // Query all 3 log tables by request_id
            $activityLogs = ActivityLogsModel::query()
                ->where('request_id', $requestId)
                ->orderBy('created_at', 'asc')
                ->get();

            $errorLogs = ErrorLogsModel::query()
                ->where('request_id', $requestId)
                ->orderBy('created_at', 'asc')
                ->get();

            $requestLogs = RequestLogsModel::query()
                ->where('request_id', $requestId)
                ->orderBy('created_at', 'asc')
                ->get();

            // Queue job runs dispatched by this request: the live ones and the finished (archived) ones; their integer ids
            // collide between the two tables, so a run is identified by its uuid.
            $queueRuns = QueueJobRunsModel::query()->where('request_id', $requestId)->with('jobType')->get()
                ->concat(QueueJobLogsModel::query()->where('request_id', $requestId)->with('jobType')->get())
                ->sortBy(fn ($run) => [$run->event_sequence ?? 9998, (string) $run->queued_at])->values();

            // Batch load user IDs from activity logs
            $userIds = $activityLogs->pluck('user_id')->filter()->unique()
                ->merge($requestLogs->pluck('user_id')->filter()->unique())
                ->unique();

            $users = [];
            if ($userIds->isNotEmpty()) {
                $users = UsersModel::query()
                    ->whereIn('id', $userIds)
                    ->select(['id', 'name', 'email'])
                    ->get()
                    ->keyBy('id')
                    ->toArray();
            }

            // Build timeline entries
            $timeline = [];

            // Add request log entries as two bookend events: request_in + response_out
            foreach ($requestLogs as $entry) {
                $user = $users[$entry->user_id] ?? null;
                $userInfo = $user ? [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                ] : null;

                // REQUEST IN — the moment the request arrived (always first)
                $timeline[] = [
                    'type' => 'request_in',
                    'id' => $entry->id,
                    'uuid' => $entry->uuid,
                    'event_sequence' => 0,
                    'created_at' => $entry->occurred_at?->toIso8601String() ?? $entry->created_at->copy()->subMilliseconds((int) $entry->duration)->toIso8601String(),
                    'data' => [
                        'url' => $entry->url,
                        'route_name' => $entry->route_name,
                        'method' => $entry->method,
                        'ip_address' => $entry->ip_address,
                        'user_agent' => $entry->user_agent,
                        'headers' => LogJson::decode($entry->getRawOriginal('headers')),
                        'payload' => LogJson::decode($entry->getRawOriginal('payload')),
                        'user' => $userInfo,
                    ],
                ];

                // RESPONSE OUT — the moment the response was sent (always last)
                $timeline[] = [
                    'type' => 'response_out',
                    'id' => $entry->id,
                    'uuid' => $entry->uuid,
                    'event_sequence' => 9999,
                    'created_at' => $entry->created_at->toIso8601String(),
                    'data' => [
                        'url' => $entry->url,
                        'method' => $entry->method,
                        'response_status' => $entry->response_status,
                        'response_body' => LogJson::decode($entry->getRawOriginal('response_body')),
                        'duration' => $entry->duration,
                        'user' => $userInfo,
                    ],
                ];
            }

            // Add activity log entries
            foreach ($activityLogs as $entry) {
                $user = $users[$entry->user_id] ?? null;

                // Calculate changed fields for updates
                $changedFields = [];
                if ($entry->action === 'update') {
                    $oldData = json_decode($entry->old_data, true) ?? [];
                    $newData = json_decode($entry->new_data, true) ?? [];
                    foreach ($newData as $field => $newValue) {
                        if (in_array($field, self::EXCLUDED_FIELDS, true)) {
                            continue;
                        }
                        $oldValue = $oldData[$field] ?? null;
                        if ($oldValue !== $newValue) {
                            $changedFields[$field] = ['old' => $oldValue, 'new' => $newValue];
                        }
                    }
                }

                $timeline[] = [
                    'type' => 'activity',
                    'event_sequence' => $entry->event_sequence,
                    'id' => $entry->id,
                    'uuid' => $entry->uuid,
                    'created_at' => $entry->created_at->toIso8601String(),
                    'data' => [
                        'module' => $entry->module,
                        'action' => $entry->action,
                        'action_type' => $entry->type,
                        'message' => $entry->message,
                        'changed_fields' => $changedFields,
                        'user' => $user ? [
                            'id' => $user['id'],
                            'name' => $user['name'],
                            'email' => $user['email'],
                        ] : null,
                    ],
                ];
            }

            // Add error log entries
            foreach ($errorLogs as $entry) {
                $timeline[] = [
                    'type' => 'error',
                    'event_sequence' => $entry->event_sequence,
                    'id' => $entry->id,
                    'uuid' => $entry->uuid,
                    'created_at' => $entry->created_at->toIso8601String(),
                    'data' => [
                        'module' => $entry->module,
                        'action' => $entry->action,
                        'message' => $entry->message,
                        'stack_trace' => $entry->stack_trace,
                        'context' => $entry->context,
                    ],
                ];
            }

            // Add queue job run entries
            foreach ($queueRuns as $entry) {
                $timeline[] = [
                    'type' => 'queue',
                    'event_sequence' => $entry->event_sequence,
                    'uuid' => $entry->uuid,
                    'created_at' => $entry->queued_at ? $entry->queued_at->toIso8601String() : now()->toIso8601String(),
                    'data' => [
                        'job_type' => $entry->jobType?->label ?? 'Unknown Job',
                        'job_type_key' => $entry->jobType?->key ?? null,
                        'status' => $entry->status,
                        'channel' => $entry->channel,
                        'priority' => $entry->priority,
                        'duration_ms' => $entry->duration_ms,
                        'attempts' => $entry->attempts,
                        'queued_at' => $entry->queued_at?->toIso8601String(),
                        'started_at' => $entry->started_at?->toIso8601String(),
                        'completed_at' => $entry->completed_at?->toIso8601String(),
                        'failed_at' => $entry->failed_at?->toIso8601String(),
                        'error_message' => $entry->error_message,
                        'dispatch_data' => $entry->dispatch_data,
                        'result' => $entry->result,
                    ],
                ];
            }

            // Sort by event_sequence (ground truth of execution order)
            // Falls back to created_at for old records without sequence
            usort($timeline, function ($a, $b) {
                $seqA = $a['event_sequence'] ?? 9998;
                $seqB = $b['event_sequence'] ?? 9998;
                if ($seqA !== $seqB) {
                    return $seqA <=> $seqB;
                }

                return strcmp($a['created_at'], $b['created_at']);
            });

            // Summary
            $summary = [
                'request_id' => $requestId,
                'total_events' => count($timeline),
                'activity_count' => count($activityLogs),
                'error_count' => count($errorLogs),
                'request_count' => count($requestLogs),
                'queue_count' => count($queueRuns),
                'request' => $requestLogs->first() ? [
                    'method' => $requestLogs->first()->method,
                    'url' => $requestLogs->first()->url,
                    'response_status' => $requestLogs->first()->response_status,
                    'duration' => $requestLogs->first()->duration,
                ] : null,
            ];

            return Helpers::success([
                'summary' => $summary,
                'timeline' => $timeline,
            ], 'Timeline retrieved successfully');

        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            throw $e;
        }
    }
}
