<?php

namespace App\Modules\Core\Messages\Announcements;

use App\Modules\Kernel\System\ScheduledTasks\Contracts\ScheduledRuns;

/** An announcement sent later, or again on a schedule, is a run of its own on the Scheduled tasks page. */
class AnnouncementsScheduledRuns implements ScheduledRuns
{
    public function type(): string
    {
        return 'announcement';
    }

    public function label(): string
    {
        return 'Announcement';
    }

    public function titles(array $ids): array
    {
        return AnnouncementsModel::withTrashed()->whereIn('id', array_unique($ids))->pluck('title', 'id')->all();
    }

    public function upcoming(): array
    {
        return AnnouncementsModel::where('status', 'scheduled')->whereNotNull('next_run_at')->orderBy('next_run_at')
            ->get(['uuid', 'title', 'is_recurring', 'cron_expression', 'next_run_at', 'created_by_id'])
            ->map(fn (AnnouncementsModel $a) => [
                'uuid' => $a->uuid, 'label' => $a->title, 'cron_expression' => $a->cron_expression, 'is_recurring' => (bool) $a->is_recurring,
                'next_run_at' => $a->next_run_at?->toIso8601String(), 'created_by_id' => $a->created_by_id,
            ])->all();
    }
}
