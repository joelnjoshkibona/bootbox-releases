<?php

namespace App\Modules\Core\Work\Dashboard;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Gate;

/**
 * The figures the switched-on modules add to Home (`"dashboard_figures"` in a module.json, each a DashboardFigure), for
 * the signed-in user. A key used twice fails loudly. Tests may register figures at runtime.
 */
class DashboardFigures
{
    /** @var array<string, class-string<DashboardFigure>> */
    private static array $registered = [];

    /** @return list<array{key: string, label: string, icon: string, value: int|float|string, hint: ?string, trend: int|float|null}> */
    public static function forUser(): array
    {
        $out = [];
        foreach (self::all() as $figure) {
            $permission = $figure->permission();
            if ($permission === null || Gate::allows('permission', [$permission])) {
                $out[] = ['key' => $figure->key(), 'label' => $figure->label(), 'icon' => $figure->icon(), 'value' => $figure->value(), 'hint' => $figure->hint(), 'trend' => $figure instanceof FigureTrend ? $figure->trend() : null];
            }
        }

        return $out;
    }

    /** @return array<string, DashboardFigure> */
    public static function all(): array
    {
        $classes = [];
        foreach (ModuleRegistry::enabled() as $module) {
            foreach ($module['manifest']['dashboard_figures'] ?? [] as $class) {
                $classes[] = [$class, $module['key']];
            }
        }
        foreach (self::$registered as $class) {
            $classes[] = [$class, 'a test'];
        }

        $out = [];
        foreach ($classes as [$class, $by]) {
            $figure = app($class);
            if (! $figure instanceof DashboardFigure) {
                throw new \LogicException("{$class} (module {$by}) must implement ".DashboardFigure::class.'.');
            }
            if (isset($out[$figure->key()])) {
                throw new \LogicException('Dashboard figure '.$figure->key().' is declared twice: '.get_class($out[$figure->key()])." and {$class}.");
            }
            $out[$figure->key()] = $figure;
        }

        return $out;
    }

    /** @param  class-string<DashboardFigure>|null  $class  null removes it */
    public static function register(string $key, ?string $class): void
    {
        if ($class === null) {
            unset(self::$registered[$key]);
        } else {
            self::$registered[$key] = $class;
        }
    }
}
