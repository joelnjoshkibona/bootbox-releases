<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

/**
 * GET /queue-manager/stats (QueueManager.list). `status_counts` and `total_runs` are the whole history (what the status tabs
 * add up to); `status_counts_24h`, `recent_by_type` and `avg_duration_ms` cover the last 24 hours. created_at is a Unix
 * integer on both tables (Laravel's queue convention), so the window is compared as one.
 */
class QueueJobRunsStatsService
{
    public const STATUSES = ['PENDING', 'RUNNING', 'COMPLETED', 'FAILED'];

    public function execute(array $data = []): array
    {
        $conn = 'logs_'.env('DB_DRIVER', 'sqlite');
        $since = now()->subDay()->getTimestamp();

        $counts = fn (string $table, ?int $from = null) => DB::connection($conn)->table($table)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->select('status', DB::raw('COUNT(*) as count'))->groupBy('status')->pluck('count', 'status')->map(fn ($n) => (int) $n)->all();

        // Live statuses come from the live table, finished ones from the archive.
        $statusCounts = $this->complete(array_intersect_key($counts('queue_job_runs'), ['PENDING' => 1, 'RUNNING' => 1]) + array_intersect_key($counts('queue_job_logs'), ['COMPLETED' => 1, 'FAILED' => 1]));
        $statusCounts24h = $this->complete(array_intersect_key($counts('queue_job_runs', $since), ['PENDING' => 1, 'RUNNING' => 1]) + array_intersect_key($counts('queue_job_logs', $since), ['COMPLETED' => 1, 'FAILED' => 1]));

        // Per job type, last 24 hours: the archive and the live table, merged by type key.
        $perType = fn (string $table) => DB::connection($conn)->table($table)
            ->join('queue_job_types', "{$table}.queue_job_type_id", '=', 'queue_job_types.id')
            ->where("{$table}.created_at", '>=', $since)
            ->select('queue_job_types.label', 'queue_job_types.key', "{$table}.status", DB::raw('COUNT(*) as total'))
            ->groupBy('queue_job_types.label', 'queue_job_types.key', "{$table}.status")->get();

        $byType = [];
        foreach ($perType('queue_job_logs')->concat($perType('queue_job_runs')) as $row) {
            $entry = &$byType[$row->key];
            $entry ??= ['label' => $row->label, 'key' => $row->key, 'total' => 0, 'completed' => 0, 'failed' => 0, 'running' => 0, 'pending' => 0];
            $entry['total'] += (int) $row->total;
            if (in_array($row->status, self::STATUSES, true)) {
                $entry[strtolower($row->status)] += (int) $row->total;
            }
            unset($entry);
        }

        $avgDuration = DB::connection($conn)->table('queue_job_logs')->where('status', 'COMPLETED')->where('created_at', '>=', $since)->avg('duration_ms');

        return Helpers::success([
            'status_counts' => $statusCounts,
            'status_counts_24h' => $statusCounts24h,
            'recent_by_type' => array_values($byType),
            'avg_duration_ms' => (int) round($avgDuration ?? 0),
            'total_types' => QueueJobTypesModel::count(),
            'total_runs' => array_sum($statusCounts),
        ], 'Stats fetched successfully');
    }

    /** Every status present, zero when none. @param array<string, int> $counts */
    private function complete(array $counts): array
    {
        return array_merge(array_fill_keys(self::STATUSES, 0), $counts);
    }
}
