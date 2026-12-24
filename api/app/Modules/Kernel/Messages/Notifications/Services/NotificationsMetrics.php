<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Named notification dispatch metrics, defined exactly once. Metric drift
 * happens when the same number is computed inline in more than one place
 * (dashboard, stats endpoint, a frontend page) with subtly different
 * definitions or zero-handling -- see CONVENTIONS §20.5 for the worked
 * example this class is.
 *
 * One named metric = one method here; callers pass the query already
 * scoped the way their screen is ({Module}ListService::scopedQuery(), a
 * wrapper's own pre-scope, or a bare Model::query() for the unscoped,
 * all-time total).
 */
final class NotificationsMetrics
{
    public const PENDING_DISPATCH_STATUSES = ['queued', 'sending'];

    public const SENT_DISPATCH_STATUSES = ['sent'];

    public const FAILED_DISPATCH_STATUSES = ['failed', 'bounced'];

    /**
     * @param  Builder  $scoped  A query already scoped to whatever this screen
     *                           should count (a plain Model::query() for the unscoped total).
     * @return array{total: int, pending: int, sent: int, failed: int}
     */
    public static function dispatchSummary(Builder $scoped): array
    {
        $counts = (clone $scoped)->withoutEagerLoads()->reorder()->toBase()
            ->groupBy('dispatch_status')
            ->pluck(DB::raw('COUNT(*)'), 'dispatch_status');

        $sum = fn (array $statuses) => (int) collect($statuses)
            ->sum(fn ($status) => (int) ($counts[$status] ?? 0));

        return [
            'total' => (int) (clone $scoped)->count(),
            'pending' => $sum(self::PENDING_DISPATCH_STATUSES),
            'sent' => $sum(self::SENT_DISPATCH_STATUSES),
            'failed' => $sum(self::FAILED_DISPATCH_STATUSES),
        ];
    }
}
