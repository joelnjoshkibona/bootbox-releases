<?php

namespace App\Platform\Reports;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Gate;

/**
 * The reports the enabled modules declare: `"reports": [class, …]` in a module.json, each a Report. A key used
 * twice fails loudly. Tests may register reports at runtime; those win.
 */
class ReportDefinitions
{
    /** @var array<string, class-string<Report>> */
    private static array $registered = [];

    /** @return array<string, Report> every report, keyed by its key */
    public static function all(): array
    {
        $out = [];
        foreach (ModuleRegistry::enabled() as $module) {
            foreach ($module['manifest']['reports'] ?? [] as $class) {
                $report = app($class);
                if (! $report instanceof Report) {
                    throw new \LogicException("{$class} (module {$module['key']}) must extend ".Report::class.'.');
                }
                if (isset($out[$report->key()])) {
                    throw new \LogicException('Report key '.$report->key().' is used twice: '.get_class($out[$report->key()])." and {$class}.");
                }
                $out[$report->key()] = $report;
            }
        }
        foreach (self::$registered as $key => $class) {
            $out[$key] = app($class);
        }

        return $out;
    }

    /** @return array<string, Report> the reports the signed-in user may open */
    public static function visible(): array
    {
        return array_filter(self::all(), fn (Report $r) => Gate::allows('permission', [$r->permission()]) && ModuleRegistry::isEnabled($r->module()));
    }

    /** The report with this key if the signed-in user may open it, else null (unknown and forbidden look the same). */
    public static function find(string $key): ?Report
    {
        return self::visible()[$key] ?? null;
    }

    /** @param  class-string<Report>|null  $class  null removes it */
    public static function register(string $key, ?string $class): void
    {
        if ($class === null) {
            unset(self::$registered[$key]);
        } else {
            self::$registered[$key] = $class;
        }
    }
}
