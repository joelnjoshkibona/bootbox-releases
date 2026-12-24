<?php

namespace App\Modules\Core\Work\Dashboard;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Work\Dashboard\Services\AnalyticsLocationScope;
use App\Modules\Kernel\Access\Roles\Services\RolesInsights;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Queue\QueueJobRunsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DashboardController
{
    /**
     * System-level dashboard stats for SYSTEM_SHELL.
     * Returns users, roles/permissions, notification health, queue health,
     * recent activity, and recent errors.
     */
    /** GET /dashboard/figures: the figures the modules add, alone (the phone's Home), each for the users its permission allows. */
    public function figures(): JsonResponse
    {
        return response()->json(Helpers::success(DashboardFigures::forUser()));
    }

    public function stats(): JsonResponse
    {
        $now = Carbon::now();
        $last24h = $now->copy()->subHours(24);
        $last7d = $now->copy()->subDays(7);

        // ── Users ──────────────────────────────────────────────────────────────
        // the same users, roles and permissions the Users and Roles pages count (2026-11-25 review: Home said 5 users,
        // 5 roles and 184 permissions where those pages said 3, 4 and 160): the organization's members, never the
        // platform's developer role or its platform-only permissions
        $scoped = fn () => UsersModel::applyRecordScope(UsersModel::query());
        $totalUsers = $scoped()->count();
        $activeUsers = $scoped()->where('users.status_id', StatusesModel::ACTIVE)->count();
        $newUsersThisWeek = $scoped()->where('users.created_at', '>=', $last7d)->count();

        // ── Access ─────────────────────────────────────────────────────────────
        $totalRoles = RolesInsights::visible()->count();
        $totalPermissions = RolesInsights::make()->permissionsTotal();

        // ── Notifications ──────────────────────────────────────────────────────
        $totalNotifications = NotificationsModel::count();
        $sentNotifications = NotificationsModel::where('status_id', StatusesModel::ACTIVE)->count();
        $pendingNotifications = NotificationsModel::where('status_id', StatusesModel::PENDING)->count();
        $failedNotifications = NotificationsModel::where('status_id', StatusesModel::INACTIVE)->count();

        // Notifications by channel (last 7 days)
        $notificationsByChannel = NotificationsModel::where('created_at', '>=', $last7d)
            ->get()
            ->groupBy(fn ($n) => $n->channel ?? 'Unknown')
            ->map(fn ($group, $name) => [
                'channel' => $name,
                'count' => $group->count(),
                'sent' => $group->where('status_id', StatusesModel::ACTIVE)->count(),
            ])
            ->values();

        // ── Queue Jobs ─────────────────────────────────────────────────────────
        $queuePending = QueueJobRunsModel::where('status', 'PENDING')->count();
        $queueRunning = QueueJobRunsModel::where('status', 'RUNNING')->count();
        $queueCompleted = QueueJobRunsModel::where('status', 'COMPLETED')
            ->where('completed_at', '>=', $last24h)->count();
        $queueFailed = QueueJobRunsModel::where('status', 'FAILED')
            ->where('failed_at', '>=', $last24h)->count();

        // ── Recent Activity / Recent Errors ────────────────────────────────────
        // Row-level feeds, not aggregate counts -- every signed-in user
        // used to see these regardless of permission, the same data
        // /api/logs/activity and /api/logs/errors already gate behind
        // Logs.list. The summary cards above stay ungated (aggregate
        // counts only, no row-level data).
        $canReadLogs = Gate::allows('permission', ['Logs.list']);

        $recentActivity = $canReadLogs
            ? ActivityLogsModel::orderBy('created_at', 'desc')
                ->limit(10)
                ->get(['module', 'action', 'message', 'user_id', 'created_at'])
                ->map(fn ($log) => [
                    'module' => $log->module,
                    'action' => $log->action,
                    'message' => $log->message,
                    'user_id' => $log->user_id,
                    'occurred_at' => Carbon::parse($log->created_at)->toIso8601String(),
                ])
            : collect();

        // error_logs has NOT NULL request_id/module/action/message/stack_trace
        // and a nullable context -- no url column at all, so the previous
        // shape's url field always rendered null. Selecting the real
        // columns instead.
        $recentErrors = $canReadLogs
            ? ErrorLogsModel::orderBy('created_at', 'desc')
                ->limit(5)
                ->get(['module', 'action', 'message', 'created_at'])
                ->map(fn ($log) => [
                    'module' => $log->module,
                    'action' => $log->action,
                    'message' => $log->message,
                    'occurred_at' => Carbon::parse($log->created_at)->toIso8601String(),
                ])
            : collect();

        return response()->json(Helpers::success([
            // summary cards
            'users' => [
                'total' => $totalUsers,
                'active' => $activeUsers,
                'inactive' => $totalUsers - $activeUsers,
                'new_this_week' => $newUsersThisWeek,
            ],
            'access' => [
                'total_roles' => $totalRoles,
                'total_permissions' => $totalPermissions,
            ],
            'notifications' => [
                'total' => $totalNotifications,
                'sent' => $sentNotifications,
                'pending' => $pendingNotifications,
                'failed' => $failedNotifications,
                'by_channel' => $notificationsByChannel,
            ],
            'queue' => [
                'pending' => $queuePending,
                'running' => $queueRunning,
                'completed_today' => $queueCompleted,
                'failed_today' => $queueFailed,
            ],
            'recent_activity' => $recentActivity,
            'recent_errors' => $recentErrors,
            // the figures the modules add (module.json "dashboard_figures"), for this user
            'figures' => DashboardFigures::forUser(),
        ], 'Dashboard stats retrieved successfully.'));
    }

    // ── Widget endpoints ───────────────────────────────────────────────────────

    /**
     * Notifications sent / failed per day for the last 14 days.
     * Shape: { labels: string[], datasets: [{ label, data[] }, ...] }
     */
    public function widgetNotificationsDaily(): JsonResponse
    {
        $days = 14;
        $start = Carbon::now()->subDays($days - 1)->startOfDay();
        $period = CarbonPeriod::create($start, '1 day', Carbon::now()->endOfDay());

        $rows = NotificationsModel::select(
            DB::raw('DATE(created_at) as day'),
            DB::raw('status_id'),
            DB::raw('COUNT(*) as total')
        )
            ->where('created_at', '>=', $start)
            ->groupBy('day', 'status_id')
            ->get()
            ->groupBy('day');

        $labels = [];
        $sent = [];
        $failed = [];

        foreach ($period as $date) {
            $key = $date->format('Y-m-d');
            $labels[] = $date->format('M d');
            $dayRows = $rows->get($key, collect());
            $sent[] = (int) $dayRows->where('status_id', StatusesModel::ACTIVE)->sum('total');
            $failed[] = (int) $dayRows->where('status_id', StatusesModel::INACTIVE)->sum('total');
        }

        return response()->json(Helpers::success([
            'labels' => $labels,
            'datasets' => [
                ['label' => 'Sent',   'data' => $sent,   'colorIndex' => 1],
                ['label' => 'Failed', 'data' => $failed, 'colorIndex' => 4],
            ],
        ], 'Widget data retrieved.'));
    }

    /**
     * Queue jobs completed / failed per day for the last 14 days.
     */
    public function widgetQueueDaily(): JsonResponse
    {
        $days = 14;
        $start = Carbon::now()->subDays($days - 1)->startOfDay();
        $period = CarbonPeriod::create($start, '1 day', Carbon::now()->endOfDay());

        $rows = QueueJobRunsModel::select(
            DB::raw('DATE(created_at) as day'),
            DB::raw('status'),
            DB::raw('COUNT(*) as total')
        )
            ->where('created_at', '>=', $start)
            ->whereIn('status', ['COMPLETED', 'FAILED'])
            ->groupBy('day', 'status')
            ->get()
            ->groupBy('day');

        $labels = [];
        $completed = [];
        $failed = [];

        foreach ($period as $date) {
            $key = $date->format('Y-m-d');
            $labels[] = $date->format('M d');
            $dayRows = $rows->get($key, collect());
            $completed[] = (int) $dayRows->where('status', 'COMPLETED')->sum('total');
            $failed[] = (int) $dayRows->where('status', 'FAILED')->sum('total');
        }

        return response()->json(Helpers::success([
            'labels' => $labels,
            'datasets' => [
                ['label' => 'Completed', 'data' => $completed, 'colorIndex' => 1],
                ['label' => 'Failed',    'data' => $failed,    'colorIndex' => 4],
            ],
        ], 'Widget data retrieved.'));
    }

    /**
     * Notification count split by channel (all time).
     * Shape: { labels: string[], data: number[] }
     */
    public function widgetNotificationChannels(): JsonResponse
    {
        $rows = NotificationsModel::get()
            ->groupBy(fn ($n) => $n->channel ?? 'Unknown');

        $labels = [];
        $data = [];

        foreach ($rows as $channel => $group) {
            $labels[] = ucfirst($channel);
            $data[] = $group->count();
        }

        return response()->json(Helpers::success([
            'labels' => $labels,
            'data' => $data,
            'total' => array_sum($data),
        ], 'Widget data retrieved.'));
    }

    /**
     * Current queue job counts by status.
     * Shape: { labels: string[], datasets: [{ label, data[] }] }
     */
    public function widgetQueueStatus(): JsonResponse
    {
        $statuses = ['PENDING', 'RUNNING', 'COMPLETED', 'FAILED'];

        $counts = QueueJobRunsModel::select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $data = array_map(fn ($s) => (int) ($counts[$s] ?? 0), $statuses);

        return response()->json(Helpers::success([
            'labels' => $statuses,
            'datasets' => [
                ['label' => 'Jobs', 'data' => $data],
            ],
        ], 'Widget data retrieved.'));
    }

    // ── Approvals widget ───────────────────────────────────────────────────────

    /**
     * Requests currently awaiting someone's approval decision.
     */
    public function widgetPendingApprovals(): JsonResponse
    {
        $count = AnalyticsLocationScope::whereLocation(RequestsModel::query(), 'location_id')->whereIn('status', [
            RequestsModel::STATUS_SUBMITTED,
            RequestsModel::STATUS_IN_REVIEW,
        ])->count();

        return response()->json(Helpers::success([
            'count' => $count,
        ], 'Widget data retrieved.'));
    }

    // ── Business Analytics widgets (Part 2/3) ──────────────────────────────────
    // Each calls straight into DashboardAnalyticsService -- the exact same methods
    // Reports\Services\BusinessReportsService (Part 4) calls for the live Reports
    // viewer, so the computation itself is never duplicated between the two.

}
