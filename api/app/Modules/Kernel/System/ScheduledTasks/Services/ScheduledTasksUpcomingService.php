<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Platform\Support\Helpers;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * GET /scheduled-tasks/upcoming (ScheduledTasks.list). Merges two sources into one "what's coming up" list: the app's
 * static cron schedule (bootstrap/app.php's withSchedule()) and every currently scheduled/recurring Announcement -- a
 * recurring announcement is itself just one more thing the scheduler checks (see ProcessDueAnnouncementsService), so it belongs
 * on the same board as drafts:prune/geoip:update. Each item says when it runs in words, when it runs next, and how its last run went.
 *
 * Announcements have no organization_id of their own (theirs is not an organization-scoped table), so an announcement shows the organization of
 * its creator's primary assignment, which is where it was written from.
 */
class ScheduledTasksUpcomingService
{
    public function execute(): array
    {
        $items = [];

        // Not app(Schedule::class) -- that singleton only gets our entries
        // registered when the CONSOLE kernel boots (see
        // AppScheduleDefinition's docblock); resolved from a web request it
        // is always empty. Building a throwaway instance and defining it
        // ourselves is the only way to read the schedule here.
        $schedule = new Schedule(config('app.timezone'));
        AppScheduleDefinition::define($schedule);

        foreach ($schedule->events() as $event) {
            // Matches the task_key TrackScheduledEventService records for
            // this same event (both derive from the ->name() set in
            // bootstrap/app.php) so a run-history row can be correlated
            // back to its entry here.
            $items[] = [
                'task_key' => 'command:'.$event->getSummaryForDisplay(),
                'task_type' => 'command',
                'label' => $event->getSummaryForDisplay(),
                'description' => CronDescription::describe($event->getExpression()),
                'cron_expression' => $event->getExpression(),
                'next_run_at' => Carbon::instance($event->nextRunDate())->toIso8601String(),
            ];
        }

        // the runs the modules schedule of their own records (an announcement sent later)
        foreach (ScheduledRunSources::all() as $type => $source) {
            $runs = $source->upcoming();
            $by = array_values(array_unique(array_filter(array_column($runs, 'created_by_id'))));
            $creators = DB::table('users')->whereIn('id', $by)->pluck('name', 'id');
            $organizations = $this->organizationsOf($by);
            foreach ($runs as $run) {
                $items[] = [
                    'task_key' => "{$type}:{$run['uuid']}",
                    'task_type' => $type,
                    'label' => $run['label'],
                    'description' => CronDescription::describe($run['cron_expression'], $run['is_recurring']),
                    'cron_expression' => $run['cron_expression'],
                    'is_recurring' => $run['is_recurring'],
                    'next_run_at' => $run['next_run_at'],
                    'organization' => $organizations[$run['created_by_id']] ?? null,
                    'created_by' => $creators[$run['created_by_id']] ?? null,
                ];
            }
        }

        $lastRuns = $this->lastRuns(array_column($items, 'task_key'));
        $items = array_map(fn (array $item) => $item + ['last_run' => $lastRuns[$item['task_key']] ?? null], $items);

        usort($items, fn ($a, $b) => strcmp((string) $a['next_run_at'], (string) $b['next_run_at']));

        return Helpers::success(['data' => $items], 'Upcoming scheduled tasks fetched successfully');
    }

    /**
     * The latest run of each task: {status, started_at, duration_ms}.
     *
     * @param  string[]  $taskKeys
     * @return array<string, array{status: string, started_at: ?string, duration_ms: ?int}>
     */
    public function lastRuns(array $taskKeys): array
    {
        if ($taskKeys === []) {
            return [];
        }

        $latest = ScheduledTaskRunsModel::query()->whereIn('task_key', $taskKeys)->groupBy('task_key')->selectRaw('MAX(id)');

        return ScheduledTaskRunsModel::query()->whereIn('id', $latest)->get()->mapWithKeys(fn (ScheduledTaskRunsModel $run) => [$run->task_key => [
            'status' => $run->status,
            'started_at' => $run->started_at?->toIso8601String(),
            'duration_ms' => $run->duration_ms,
        ]])->all();
    }

    /**
     * The name of the organization of each user's primary assignment (else their first).
     *
     * @param  int[]  $userIds
     * @return array<int, string>
     */
    private function organizationsOf(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = DB::table('user_locations')
            ->join('locations', 'locations.id', '=', 'user_locations.location_id')
            ->join('locations as organizations', 'organizations.id', '=', 'locations.organization_id')
            ->whereIn('user_locations.user_id', $userIds)->whereNull('user_locations.deleted_at')
            ->orderByDesc('user_locations.is_primary')->orderBy('user_locations.created_at')
            ->get(['user_locations.user_id', 'organizations.name']);

        return $rows->unique('user_id')->pluck('name', 'user_id')->all();
    }
}
