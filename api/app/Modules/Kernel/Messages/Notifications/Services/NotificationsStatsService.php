<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

/**
 * Returns notification counts grouped by status, joined with the statuses table
 * for human-readable name and code values. Useful for dashboard widgets.
 */
class NotificationsStatsService
{
    public function execute(array $data = []): array
    {
        try {
            return $this->process($data);
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function process(array $data): array
    {
        // Bug fix: the statuses table has no "code" column (see
        // create_statuses_table migration — only id/name/color/description
        // plus audit fields exist), so selecting/grouping by "s.code" always
        // threw "Unknown column 's.code' in 'field list'" and this endpoint
        // 500'd unconditionally. Dropped the non-existent column.
        $stats = DB::table(NotificationsModel::TABLE.' as n')
            ->join(StatusesModel::TABLE.' as s', 'n.status_id', '=', 's.id')
            ->whereNull('n.deleted_at')
            ->groupBy('n.status_id', 's.name', 's.color')
            ->select([
                'n.status_id',
                's.name  as status_name',
                's.color as status_color',
                DB::raw('COUNT(*) as total'),
            ])
            ->orderByDesc('total')
            ->get()
            ->toArray();

        // The frontend stats bar (NotificationsListPage.vue) shows Pending/
        // Sent/Failed counts — that's the dispatch pipeline (dispatch_status:
        // queued/sending/sent/failed/bounced), a different concept from the
        // generic workflow status_id grouped above (which only ever holds
        // Active/Inactive/Pending — "read" transitions status_id to Active,
        // it doesn't track delivery outcome). Derive the three counts the
        // UI actually needs from dispatch_status directly, via the one
        // shared definition (CONVENTIONS §20.5) instead of inline here —
        // NJIWA's own dashboard/frontend once each computed this slightly
        // differently.
        $summary = NotificationsMetrics::dispatchSummary(NotificationsModel::query()) + ['by_status' => $stats];

        return Helpers::success($summary, __('messages.retrieved', ['resource' => 'Notification stats']));
    }
}
