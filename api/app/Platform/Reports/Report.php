<?php

namespace App\Platform\Reports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A report: a definition over a module's data. A module ships its reports by naming their classes in its
 * module.json, `"reports": ["App\\Modules\\…\\Reports\\FilesReport"]`; the Reports module finds them there
 * (ReportDefinitions) and serves the viewer from the definition alone, so the viewer names no field of its own.
 *
 * - `source()` is the rows: a query whose selected columns are the field keys, already scoped to what the user may
 *   see (the module's own model scopes: the organization, soft deletes; a location-bearing module applies its list
 *   service's scope). The viewer wraps it as a subquery, so every field key is a plain column there: filters, sorts,
 *   search, counts and totals all work on joins and calculated columns alike.
 * - `rows()` instead of `source()`, when the rows are worked out in code rather than read by one query (figures that
 *   are computed, never stored): an iterable of arrays keyed by the field keys and `rowKey()`. They become a query of
 *   bound values (LiteralRows), so the viewer filters, sorts, totals and charts them like any source. They are worked
 *   out once per request (the rows, counts, totals and chart a viewer asks for, an export's pages) and, if
 *   `rowsCacheSeconds()` is above 0, kept that long for the same organization and user. Give one of the two.
 * - `fields()` are the columns, in order: key, label, type (text, number, money, date), `group` (rows can be grouped
 *   and charted by it) and `agg` (a number column's default total: sum, avg, count, min or max).
 * - `quick()` names the quick-tab field: 'status' gives All plus that field's values with counts; ['key' =>
 *   'status', 'values' => [...]] fixes the values and their order; null, no quick tabs.
 * - `sorts()` lists the sorts as [['value' => field key, 'label' => …]]; null gives the date, money and number
 *   fields in field order. They are the list contract's allowlisted sorts: nothing else is ever sorted on.
 * - `view()` is how the report opens when the user has no default view of their own or shared: the columns in
 *   order, the pinned ones, the totals, a group, the sort and the chart ("The report as it comes"). Any part left out
 *   is the viewer's own default (every column, the first sort, a chart of the first groupable and number fields).
 */
abstract class Report
{
    public const TYPES = ['text', 'number', 'money', 'date'];

    public const AGGREGATES = ['sum', 'avg', 'count', 'min', 'max'];

    public const CHART_TYPES = ['column', 'bar', 'line', 'area', 'pie', 'scatter', 'kpi'];

    /** Unique across modules; the address of the report (/reports/view/{key}). */
    abstract public function key(): string;

    abstract public function name(): string;

    /** The module (its module.json key) whose data this is. */
    abstract public function module(): string;

    /** @return Builder|QueryBuilder the rows; selected columns named as the field keys. Give this or rows(). */
    public function source(): Builder|QueryBuilder
    {
        throw new \LogicException(static::class.' must give its rows: source() (a query) or rows() (worked out in code).');
    }

    /** @return iterable<array<string, mixed>> rows worked out in code, keyed by the field keys and rowKey(). Give this or source(). */
    public function rows(): iterable
    {
        throw new \LogicException(static::class.' must give its rows: source() (a query) or rows() (worked out in code).');
    }

    /** How long rows() are kept for the same organization and user, beyond the one request; 0 keeps them for the request only. */
    public function rowsCacheSeconds(): int
    {
        return 0;
    }

    /** Whether the report works its rows out in code (it overrides rows() rather than source()). */
    final public function computesRows(): bool
    {
        $rows = (new \ReflectionMethod($this, 'rows'))->getDeclaringClass()->getName() !== self::class;
        $source = (new \ReflectionMethod($this, 'source'))->getDeclaringClass()->getName() !== self::class;
        if ($rows === $source) {
            throw new \LogicException(static::class.' must give exactly one of source() (a query) and rows() (worked out in code).');
        }

        return $rows;
    }

    /** @return list<array{key: string, label: string, type: string, group?: bool, agg?: string|null}> */
    abstract public function fields(): array;

    public function description(): string
    {
        return '';
    }

    /** Who may open the report: by default whoever may list the module's records. */
    public function permission(): string
    {
        return $this->module().'.list';
    }

    /** the quick-tab field. @return string|array{key: string, values?: list<string>|null}|null */
    public function quick(): string|array|null
    {
        return null;
    }

    /** the sorts offered. @return list<array{value: string, label: string}>|null */
    public function sorts(): ?array
    {
        return null;
    }

    /**
     * how the report opens, any part of a saved view's state: cols, pinned, aggs, group, sort, order and chart
     * (type, x, bucket, ys [[key, agg]], series, top, labels). Null opens it the viewer's own way.
     *
     * @return array<string, mixed>|null
     */
    public function view(): ?array
    {
        return null;
    }

    /** The column that tells rows apart (the sort's tie-breaker). */
    public function rowKey(): string
    {
        return 'id';
    }

    /** Fields searched by the report's own search box; by default its text fields. @return list<string> */
    public function searchable(): array
    {
        return array_values(array_map(fn ($f) => $f['key'], array_filter($this->normalizedFields(), fn ($f) => $f['type'] === 'text')));
    }

    /** @return list<array{key: string, label: string, type: string, group: bool, agg: string|null}> */
    final public function normalizedFields(): array
    {
        $out = [];
        foreach ($this->fields() as $f) {
            $type = $f['type'] ?? 'text';
            if (empty($f['key']) || ! in_array($type, self::TYPES, true)) {
                throw new \LogicException(static::class.': field "'.($f['key'] ?? '?').'" needs a key and one of the types '.implode('|', self::TYPES).'.');
            }
            $agg = $f['agg'] ?? null;
            if ($agg !== null && (! in_array($agg, self::AGGREGATES, true) || ! in_array($type, ['number', 'money'], true))) {
                throw new \LogicException(static::class.': field "'.$f['key'].'" may total only as a number or money field, with one of '.implode('|', self::AGGREGATES).'.');
            }
            $out[] = ['key' => $f['key'], 'label' => $f['label'] ?? $f['key'], 'type' => $type, 'group' => (bool) ($f['group'] ?? false), 'agg' => $agg];
        }
        if ($out === []) {
            throw new \LogicException(static::class.' must declare at least one field.');
        }

        return $out;
    }

    /** the quick tabs' field and fixed values, or null. @return array{key: string, values: list<string>|null}|null */
    final public function normalizedQuick(): ?array
    {
        $q = $this->quick();
        if ($q === null) {
            return null;
        }
        $q = is_string($q) ? ['key' => $q, 'values' => null] : ['key' => $q['key'] ?? '', 'values' => isset($q['values']) ? array_values(array_map('strval', $q['values'])) : null];
        if (! in_array($q['key'], $this->fieldKeys(), true)) {
            throw new \LogicException(static::class.': the quick-tab field "'.$q['key'].'" is not one of its fields.');
        }

        return $q;
    }

    /** the declared sorts, or the date, money and number fields in field order (else the first field). @return list<array{value: string, label: string}> */
    final public function normalizedSorts(): array
    {
        $fields = $this->normalizedFields();
        $declared = $this->sorts();
        if ($declared) {
            $keys = $this->fieldKeys();
            foreach ($declared as $s) {
                if (! in_array($s['value'] ?? null, $keys, true)) {
                    throw new \LogicException(static::class.': the sort "'.($s['value'] ?? '?').'" is not one of its fields.');
                }
            }

            return array_values(array_map(fn ($s) => ['value' => $s['value'], 'label' => $s['label'] ?? $s['value']], $declared));
        }
        $sorts = array_values(array_map(fn ($f) => ['value' => $f['key'], 'label' => $f['label']], array_filter($fields, fn ($f) => in_array($f['type'], ['date', 'money', 'number'], true))));

        return $sorts ?: [['value' => $fields[0]['key'], 'label' => $fields[0]['label']]];
    }

    /** the declared opening view, checked against the report's fields and sorts. @return array<string, mixed>|null */
    final public function normalizedView(): ?array
    {
        $view = $this->view();
        if ($view === null) {
            return null;
        }
        $fields = collect($this->normalizedFields());
        $keys = $fields->pluck('key')->all();
        $groupable = $fields->where('group', true)->pluck('key')->all();
        $numeric = $fields->whereIn('type', ['number', 'money'])->pluck('key')->all();
        $fail = fn (string $what) => throw new \LogicException(static::class.': its view '.$what.'.');
        $unknown = array_diff(array_keys($view), ['cols', 'pinned', 'aggs', 'group', 'sort', 'order', 'chart']);
        if ($unknown) {
            $fail('has '.implode(', ', $unknown).', which a view does not hold');
        }
        if (array_diff($view['cols'] ?? [], $keys) || array_diff($view['pinned'] ?? [], $view['cols'] ?? $keys)) {
            $fail('shows or pins a column that is not one of its fields');
        }
        foreach ($view['aggs'] ?? [] as $k => $a) {
            if (! in_array($k, $numeric, true) || ($a !== '' && ! in_array($a, self::AGGREGATES, true))) {
                $fail("totals \"{$k}\", which is not a number field, or with an unknown total");
            }
        }
        if (($view['group'] ?? '') !== '' && ! in_array($view['group'], $groupable, true)) {
            $fail('groups by a field that does not group');
        }
        if (isset($view['sort']) && ! in_array($view['sort'], array_column($this->normalizedSorts(), 'value'), true)) {
            $fail('sorts by something that is not one of its sorts');
        }
        if (isset($view['order']) && ! in_array($view['order'], ['asc', 'desc'], true)) {
            $fail('orders other than asc or desc');
        }
        if (isset($view['chart'])) {
            $c = $view['chart'];
            if (! in_array($c['type'] ?? '', self::CHART_TYPES, true) || ! in_array($c['x'] ?? '', $groupable, true) || ! in_array($c['series'] ?? '', ['', ...$groupable], true)) {
                $fail('charts a type, an axis or a split it cannot');
            }
            foreach ($c['ys'] ?? [] as $y) {
                if (! in_array($y['key'] ?? '', $numeric, true) || ! in_array($y['agg'] ?? '', self::AGGREGATES, true)) {
                    $fail('charts a measure that is not a number field');
                }
            }
        }

        return $view;
    }

    /** @return list<string> */
    final public function fieldKeys(): array
    {
        return array_column($this->normalizedFields(), 'key');
    }

    /** The definition the viewer is built from (GET /reports/view/{key}). */
    final public function toDefinition(): array
    {
        $this->computesRows();

        return [
            'key' => $this->key(),
            'name' => $this->name(),
            'description' => $this->description(),
            'module' => $this->module(),
            'fields' => $this->normalizedFields(),
            'quick' => $this->normalizedQuick(),
            'sorts' => $this->normalizedSorts(),
            'view' => $this->normalizedView(),
        ];
    }
}
