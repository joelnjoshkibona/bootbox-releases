<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Modules\Kernel\System\ScheduledTasks\Contracts\ScheduledRuns;
use App\Platform\Modules\ModuleRegistry;
use LogicException;

/** The ScheduledRuns the enabled modules declare ("scheduled_runs" in module.json), by their type. */
class ScheduledRunSources
{
    /** @return array<string, ScheduledRuns> */
    public static function all(): array
    {
        $out = [];
        foreach (ModuleRegistry::enabled() as $key => $module) {
            $class = $module['manifest']['scheduled_runs'] ?? null;
            if ($class === null) {
                continue;
            }
            $runs = app($class);
            if (! $runs instanceof ScheduledRuns) {
                throw new LogicException("{$key} declares {$class} as its scheduled runs, which is not a ScheduledRuns");
            }
            $out[$runs->type()] = $runs;
        }

        return $out;
    }

    /** @return array<string, string> every run type's label: the platform's commands, then the modules' */
    public static function labels(): array
    {
        return ['command' => 'Command'] + array_map(fn (ScheduledRuns $r) => $r->label(), self::all());
    }

    /** A run's name from its module, or null (a command, or a type no module declares now). */
    public static function title(string $type, ?int $referenceId): ?string
    {
        $source = self::all()[$type] ?? null;

        return $source && $referenceId ? ($source->titles([$referenceId])[$referenceId] ?? null) : null;
    }
}
