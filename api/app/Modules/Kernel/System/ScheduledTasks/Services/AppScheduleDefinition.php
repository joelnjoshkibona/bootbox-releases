<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Console\Scheduling\Schedule;

/**
 * The app's cron schedule: the platform's own commands, then every enabled module's "schedule" entries from its
 * module.json. Each entry is a command, a frequency (a Laravel schedule method such as daily,
 * everyFiveMinutes) or a cron expression, and optionally without_overlapping:
 *
 *     "schedule": [{ "command": "approvals:notify", "frequency": "everyFiveMinutes", "without_overlapping": true },
 *                  { "command": "tasks:remind", "frequency": "dailyAt", "at": "08:00" }]   ("at" is the method's argument)
 *
 * Every event is tracked (TrackScheduledEventService) so the Scheduled tasks screen lists its runs.
 *
 * Laravel only runs the withSchedule() closure when the console kernel boots, never during an HTTP request, so the
 * Scheduled tasks screen builds a throwaway Schedule and calls define() on it to read the expressions and next runs.
 */
class AppScheduleDefinition
{
    /** The platform's own commands (not a module's). */
    private const PLATFORM = [
        // MaxMind updates GeoLite2 roughly weekly; monthly keeps country lookups accurate enough.
        ['command' => 'geoip:update', 'frequency' => 'monthly'],
    ];

    public static function define(Schedule $schedule): void
    {
        foreach (self::entries() as $entry) {
            $event = $schedule->command($entry['command'])->name($entry['command']);
            isset($entry['cron']) ? $event->cron($entry['cron']) : $event->{$entry['frequency'] ?? 'daily'}(...(isset($entry['at']) ? [$entry['at']] : []));
            if ($entry['without_overlapping'] ?? false) {
                $event->withoutOverlapping();
            }
            app(TrackScheduledEventService::class)->track($event, 'command:'.$entry['command']);
        }
    }

    /** @return list<array> the platform's entries, then each enabled module's */
    public static function entries(): array
    {
        $entries = self::PLATFORM;
        foreach (ModuleRegistry::enabled() as $module) {
            foreach ($module['manifest']['schedule'] ?? [] as $entry) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }
}
