<?php

namespace App\Modules\Core\Work\Calendar\Services;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ModuleActions;
use App\Platform\Http\SelectController;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * the modules whose module.json names their dates (`"calendar": { "start", "end"? }`) are the calendar's sources.
 * A user sees a source only with its {Module}.list, and only the records its list would show them: the organization
 * (the model's own scope) and, for a location-scoped module, the locations they reach (as the website's pickers do).
 */
class CalendarSources
{
    /** The colors a source takes, in source order (the web maps each to its classes). */
    public const COLORS = ['blue', 'emerald', 'amber', 'violet', 'rose', 'cyan', 'lime', 'orange'];

    /** At most this many records per source in one answer. */
    public const LIMIT = 500;

    /**
     * Every module on the calendar, checked: its columns must be date or datetime columns of its table.
     *
     * @return list<array{module: string, label: string, color: string, model: class-string, table: string, start: string, end: ?string, title: string}>
     */
    public function all(): array
    {
        $out = [];
        foreach (ModuleRegistry::enabled() as $module => $entry) {
            $cfg = $entry['manifest']['calendar'] ?? null;
            if (! is_array($cfg)) {
                continue;
            }
            $model = ModuleActions::model($module);
            $table = (new $model)->getTable();
            $start = (string) ($cfg['start'] ?? '');
            $end = isset($cfg['end']) ? (string) $cfg['end'] : null;
            foreach (array_filter([$start, $end]) as $column) {
                if (! preg_match('/^[a-z_][a-z0-9_]*$/', $column) || ! Schema::hasColumn($table, $column) || ! in_array(Schema::getColumnType($table, $column), ['date', 'datetime', 'timestamp'], true)) {
                    throw new LogicException("{$module}'s calendar names {$column}, which is not a date or datetime column of {$table}.");
                }
            }
            $out[] = [
                'module' => $module,
                'label' => (string) ($entry['manifest']['menu'][0]['title'] ?? $module),
                'color' => self::COLORS[count($out) % count(self::COLORS)],
                'model' => $model,
                'table' => $table,
                'start' => $start,
                'end' => $end,
                'title' => SelectController::resolveLabelColumn(null, $model, $table) ?? 'id',
            ];
        }

        return $out;
    }

    /** The sources $user may list. */
    public function sourcesFor(UsersModel $user): array
    {
        return array_values(array_filter($this->all(), fn ($s) => Gate::forUser($user)->allows('permission', ["{$s['module']}.list"])));
    }

    /**
     * Each source's records overlapping [$from, $to] (days): start on or before $to, and end (else start) on or after $from.
     *
     * @return list<array{module: string, uuid: string, title: string, start: string, end: ?string}>
     */
    public function items(array $sources, string $from, string $to): array
    {
        $items = [];
        foreach ($sources as $s) {
            $query = $s['model']::query();
            SelectController::scopeToAccessibleLocations($query, $s['model']);
            $wrap = fn (string $c) => $query->getQuery()->getGrammar()->wrap($c);
            $last = $s['end'] !== null ? "COALESCE({$wrap($s['end'])}, {$wrap($s['start'])})" : $wrap($s['start']);
            $rows = $query->whereNotNull($s['start'])
                ->where($s['start'], '<=', "{$to} 23:59:59")
                ->whereRaw("{$last} >= ?", [$from])
                ->orderBy($s['start'])->limit(self::LIMIT)
                ->get(array_values(array_unique(['uuid', $s['title'], $s['start'], ...array_filter([$s['end']])])));
            foreach ($rows as $row) {
                $start = substr((string) $row->getRawOriginal($s['start']), 0, 10);
                $end = $s['end'] !== null && $row->getRawOriginal($s['end']) !== null ? substr((string) $row->getRawOriginal($s['end']), 0, 10) : null;
                $items[] = ['module' => $s['module'], 'uuid' => (string) $row->uuid, 'title' => (string) $row->getRawOriginal($s['title']), 'start' => $start, 'end' => $end !== null && $end > $start ? $end : null];
            }
        }

        return $items;
    }
}
