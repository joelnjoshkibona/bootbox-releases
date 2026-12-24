<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Contracts;

/**
 * Runs a module schedules of its own records (an announcement sent later), beside the platform's commands: their
 * names on the Scheduled tasks page and what is coming. A module declares the class in its module.json,
 * `"scheduled_runs": "App\\Modules\\...\\AnnouncementsScheduledRuns"`; a switched-off module shows nothing.
 */
interface ScheduledRuns
{
    /** The run's task_type ("announcement"); its task_key is "<type>:<uuid>". */
    public function type(): string;

    /** The type's label in the list's filter. */
    public function label(): string;

    /**
     * Each run's name, by its reference_id (trashed records keep theirs).
     *
     * @param  int[]  $ids
     * @return array<int, string>
     */
    public function titles(array $ids): array;

    /**
     * What is coming, soonest first is not needed (the page sorts).
     *
     * @return list<array{uuid: string, label: string, cron_expression: ?string, is_recurring: bool, next_run_at: ?string, created_by_id: ?int}>
     */
    public function upcoming(): array;
}
