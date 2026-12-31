<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Reports\Report;
use App\Platform\Reports\ReportRow;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A report's rows (GET /reports/view/{key}/rows): the list contract over the report's source. Its filter
 * fields, allowlisted filters, sorts and searched columns all come from the report's definition; nothing else
 * can be filtered or sorted on. `params[paginate]=false` ("All rows") is refused above the `report_all_rows_limit`
 * setting, so a large report is exported instead.
 *
 * The aggregate (GET …/aggregate), the quick tabs' counts (GET …/counts), the groups (GET …/aggregate?group=…) and the
 * chart's figures (GET …/chart) use the same scope, so the strip, the tabs, the subtotals and the chart always agree
 * with the table. A date field groups and charts by its day (day, week or month on the chart).
 */
class ReportRowsService
{
    use ListServiceTrait;

    public const ALL_ROWS_LIMIT = 5000;

    /** The chart reads at most this many (category, series) pairs, and draws at most this many series. */
    public const CHART_MAX_GROUPS = 2000;

    public const CHART_MAX_SERIES = 10;

    private Report $report;

    /** A copy of this service for one report. */
    public function for(Report $report): static
    {
        $service = clone $this;
        $service->report = $report;

        return $service;
    }

    public function execute(array $data): array
    {
        $data = $this->validateData($data);
        $data['params']['sort'] = $this->allowedSort($data['params']['sort'] ?? null);
        $data['params']['order'] = in_array($data['params']['order'] ?? null, ['asc', 'desc'], true) ? $data['params']['order'] : 'desc';

        $all = in_array($data['params']['paginate'] ?? null, [false, 'false', '0', 0], true);
        if ($all) {
            $limit = $this->allRowsLimit();
            $total = $this->scopedQuery($this->groupQuery($data), $data)->toBase()->reorder()->getCountForPagination();
            if ($total > $limit) {
                return Helpers::error(__('This view has :total rows, more than :limit can show at once. Export it instead.', ['total' => $total, 'limit' => $limit]), 422, ['total' => $total, 'limit' => $limit]);
            }
        }

        $result = $this->processListQuery($data, $this->groupQuery($data));

        return Helpers::success($result, 'Records fetched successfully');
    }

    /**
     * The rows' base query; with `group` and `group_values` only the rows of those groups (an unfolded group's rows),
     * ordered by their group first so a group's rows stay together.
     */
    public function groupQuery(array $data): Builder
    {
        $query = ReportRow::over($this->report);
        $group = $data['group'] ?? null;
        if (! $group) {
            return $query;
        }
        $expr = $this->groupExpression($group);
        if (array_key_exists('group_values', $data) && is_array($data['group_values'])) {
            $values = array_map('strval', $data['group_values']);
            $nulls = in_array('', $values, true);
            $query->where(function ($q) use ($expr, $values, $nulls) {
                $q->whereIn(DB::raw($expr), $values);
                if ($nulls) {
                    $q->orWhereRaw("{$expr} IS NULL");
                }
            });
        }

        return $query->orderByRaw($expr.($this->isDate($group) ? ' DESC' : ' ASC'));
    }

    /**
     * Totals over every row the view matches, whatever page is shown: one figure per number field, with the field's
     * default total or the one asked for (`aggs[field]=sum|avg|count|min|max`, empty for none), and the row count.
     */
    public function aggregate(array $data): array
    {
        $data = $this->validateData($data);
        $fields = collect($this->report->normalizedFields())->whereIn('type', ['number', 'money'])->keyBy('key');
        $asked = is_array($data['aggs'] ?? null) ? $data['aggs'] : [];
        $aggs = [];
        foreach ($fields as $key => $f) {
            $agg = array_key_exists($key, $asked) ? ($asked[$key] ?: null) : $f['agg'];
            if ($agg !== null && in_array($agg, Report::AGGREGATES, true)) {
                $aggs[$key] = $agg;
            }
        }

        $query = $this->scopedQuery(ReportRow::over($this->report), $data)->toBase()->reorder();
        $grammar = $query->getGrammar();
        $query->selectRaw('COUNT(*) as aggregate__rows');
        foreach ($aggs as $key => $agg) {
            $column = $grammar->wrap(ReportRow::TABLE.'.'.$key);
            $query->selectRaw(strtoupper($agg === 'avg' ? 'AVG' : $agg)."({$column}) as ".$grammar->wrap('aggregate__'.$key));
        }
        $row = (array) $query->first();

        $totals = [];
        foreach ($aggs as $key => $agg) {
            $v = $row['aggregate__'.$key] ?? null;
            $totals[$key] = ['agg' => $agg, 'value' => $v === null ? null : $v + 0];
        }

        $out = ['rows' => (int) ($row['aggregate__rows'] ?? 0), 'totals' => $totals];
        if (! empty($data['group'])) {
            $out['groups'] = $this->groups($data, $aggs);
        }
        if (! empty($data['group_counts'])) {
            $out['group_counts'] = $this->groupCounts($data);
        }

        return Helpers::success($out);
    }

    /**
     * Group by one field (the viewer's Group): each group's value, its row count and its subtotals (the same totals as the strip),
     * paged by group. Dates group by day, newest first; other fields by size, largest first.
     *
     * @param  array<string, string>  $aggs  field key => sum|avg|count|min|max
     * @param  bool  $all  every group, unpaged (an export's subtotals)
     */
    public function groups(array $data, array $aggs, bool $all = false): array
    {
        $key = $data['group'];
        $expr = $this->groupExpression($key);
        $grammar = ReportRow::query()->getQuery()->getGrammar();
        $base = $this->scopedQuery(ReportRow::over($this->report), $data)->toBase()->reorder();

        $total = (int) (clone $base)->selectRaw("COUNT(DISTINCT COALESCE({$expr}, '')) as n")->value('n');
        $perPage = max(1, min(100, (int) ($data['params']['per_page'] ?? 25)));
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($lastPage, (int) ($data['params']['page'] ?? 1)));

        $query = (clone $base)->selectRaw("{$expr} as group__value")->selectRaw('COUNT(*) as group__rows')->groupByRaw($expr);
        foreach ($aggs as $field => $agg) {
            $column = $grammar->wrap(ReportRow::TABLE.'.'.$field);
            $query->selectRaw(strtoupper($agg)."({$column}) as ".$grammar->wrap('group__'.$field));
        }
        $this->isDate($key) ? $query->orderByRaw("{$expr} DESC") : $query->orderByDesc('group__rows')->orderByRaw("{$expr} ASC");

        if (! $all) {
            $query->offset(($page - 1) * $perPage)->limit($perPage);
        }
        $data = $query->get()->map(function ($r) use ($aggs) {
            $r = (array) $r;
            $totals = [];
            foreach ($aggs as $field => $agg) {
                $v = $r['group__'.$field] ?? null;
                $totals[$field] = ['agg' => $agg, 'value' => $v === null ? null : $v + 0];
            }

            return ['value' => $r['group__value'] === null ? '' : (string) $r['group__value'], 'rows' => (int) $r['group__rows'], 'totals' => $totals];
        })->all();

        return ['field' => $key, 'data' => $data, 'meta' => ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => $lastPage]];
    }

    /** How many groups each groupable field makes over the rows the view matches (the Group dialog's counts). */
    public function groupCounts(array $data): array
    {
        $out = [];
        foreach ($this->report->normalizedFields() as $f) {
            if (! $f['group']) {
                continue;
            }
            $expr = $this->groupExpression($f['key']);
            $out[$f['key']] = (int) $this->scopedQuery(ReportRow::over($this->report), $data)->toBase()->reorder()
                ->selectRaw("COUNT(DISTINCT COALESCE({$expr}, '')) as n")->value('n');
        }

        return $out;
    }

    /**
     * The chart's figures (the viewer's chart builder) over every row the view matches: the X axis (a groupable field; a date by
     * day, week or month), one or more measures (a number field and its aggregate), or one measure split by a series
     * field, and the top N categories, largest first. Dates stay in order and are never cut to a top N.
     *
     * @return array{categories: list<string>, series: list<array{key: string, agg: string, name: string|null, data: list<float|int|null>}>, truncated: bool}
     */
    public function chart(array $data): array
    {
        $fields = collect($this->report->normalizedFields())->keyBy('key');
        $valid = validator($data, [
            'x' => ['required', 'string', function ($a, $v, $fail) use ($fields) {
                if (! ($fields[$v]['group'] ?? false)) {
                    $fail(__('The X axis must be a field the report can group by.'));
                }
            }],
            'bucket' => ['nullable', 'in:day,week,month'],
            'ys' => ['required', 'array', 'min:1', 'max:5'],
            'ys.*.key' => ['required', 'string', function ($a, $v, $fail) use ($fields) {
                if (! in_array($fields[$v]['type'] ?? null, ['number', 'money'], true)) {
                    $fail(__('A measure must be a number field of the report.'));
                }
            }],
            'ys.*.agg' => ['required', 'in:'.implode(',', Report::AGGREGATES)],
            'series' => ['nullable', 'string', function ($a, $v, $fail) use ($fields, $data) {
                if ($v !== '' && (! ($fields[$v]['group'] ?? false) || $fields[$v]['type'] === 'date' || $v === ($data['x'] ?? null))) {
                    $fail(__('A series must be another field the report can group by, not a date.'));
                }
            }],
            'top' => ['nullable', 'integer', 'min:0', 'max:50'],
        ])->validate();

        $x = $valid['x'];
        $isDate = $fields[$x]['type'] === 'date';
        $bucket = $valid['bucket'] ?? 'month';
        $series = ($valid['series'] ?? '') ?: null;
        $ys = array_values(array_map(fn ($y) => ['key' => $y['key'], 'agg' => $y['agg']], $valid['ys']));
        if ($series) {
            $ys = [$ys[0]];
        }
        $top = (int) ($valid['top'] ?? 0);

        $listData = $this->validateData($data);
        $grammar = ReportRow::query()->getQuery()->getGrammar();
        $xExpr = $this->groupExpression($x);
        $query = $this->scopedQuery(ReportRow::over($this->report), $listData)->toBase()->reorder()
            ->selectRaw("{$xExpr} as chart__x")->groupByRaw($xExpr);
        if ($series) {
            $sExpr = $this->groupExpression($series);
            $query->selectRaw("{$sExpr} as chart__s")->groupByRaw($sExpr);
        }
        foreach (array_unique(array_column($ys, 'key')) as $i => $key) {
            $column = $grammar->wrap(ReportRow::TABLE.'.'.$key);
            $query->selectRaw("SUM({$column}) as chart__sum_{$i}, COUNT({$column}) as chart__count_{$i}, MIN({$column}) as chart__min_{$i}, MAX({$column}) as chart__max_{$i}");
        }
        $keyIndex = array_flip(array_values(array_unique(array_column($ys, 'key'))));
        $rows = $query->limit(self::CHART_MAX_GROUPS + 1)->get();
        $truncated = $rows->count() > self::CHART_MAX_GROUPS;

        // Cells: [category][series value] => per measure key: sum, count, min, max (dates folded into their bucket).
        $cells = [];
        foreach ($rows->take(self::CHART_MAX_GROUPS) as $r) {
            $r = (array) $r;
            $cat = $r['chart__x'] === null ? '' : (string) $r['chart__x'];
            if ($isDate && $cat !== '') {
                $cat = $this->bucket($cat, $bucket);
            }
            $sv = $series ? ($r['chart__s'] === null ? '' : (string) $r['chart__s']) : '';
            foreach ($keyIndex as $key => $i) {
                $c = &$cells[$cat][$sv][$key];
                $sum = $r["chart__sum_{$i}"];
                $c = [
                    'sum' => ($c['sum'] ?? 0) + ($sum ?? 0),
                    'count' => ($c['count'] ?? 0) + (int) $r["chart__count_{$i}"],
                    'min' => $this->pick($c['min'] ?? null, $r["chart__min_{$i}"], 'min'),
                    'max' => $this->pick($c['max'] ?? null, $r["chart__max_{$i}"], 'max'),
                ];
                unset($c);
            }
        }
        $value = function (?array $c, string $agg) {
            if (! $c || ($c['count'] === 0 && $agg !== 'count')) {
                return $agg === 'count' || $agg === 'sum' ? 0 : null;
            }
            $v = match ($agg) {
                'sum' => $c['sum'],
                'avg' => $c['count'] ? $c['sum'] / $c['count'] : null,
                'count' => $c['count'],
                'min' => $c['min'],
                'max' => $c['max'],
            };

            return $v === null ? null : round($v + 0, 2);
        };

        $categories = array_keys($cells);
        $seriesValues = $series ? array_values(array_unique(array_merge(...array_map(fn ($c) => array_keys($c), array_values($cells) ?: [[]])))) : [''];
        $out = [];
        if ($series) {
            $y = $ys[0];
            foreach ($seriesValues as $sv) {
                $out[] = ['key' => $y['key'], 'agg' => $y['agg'], 'name' => (string) $sv, 'data' => array_map(fn ($cat) => $value($cells[$cat][$sv][$y['key']] ?? null, $y['agg']), $categories)];
            }
        } else {
            foreach ($ys as $y) {
                $out[] = ['key' => $y['key'], 'agg' => $y['agg'], 'name' => null, 'data' => array_map(fn ($cat) => $value($cells[$cat][''][$y['key']] ?? null, $y['agg']), $categories)];
            }
        }

        // Dates in order; anything else largest first (the sum over the series), cut to the top N.
        $order = array_keys($categories);
        if ($isDate) {
            usort($order, fn ($a, $b) => strcmp($categories[$a], $categories[$b]));
        } else {
            $totals = array_map(fn ($i) => array_sum(array_map(fn ($s) => (float) ($s['data'][$i] ?? 0), $out)), $order);
            usort($order, fn ($a, $b) => $totals[$b] <=> $totals[$a] ?: strcmp($categories[$a], $categories[$b]));
            if ($top > 0) {
                $order = array_slice($order, 0, $top);
            }
        }
        if ($series && count($out) > self::CHART_MAX_SERIES) {
            usort($out, fn ($a, $b) => array_sum(array_map('floatval', $b['data'])) <=> array_sum(array_map('floatval', $a['data'])));
            $out = array_slice($out, 0, self::CHART_MAX_SERIES);
            $truncated = true;
        }

        return [
            'categories' => array_map(fn ($i) => $categories[$i], $order),
            'series' => array_map(fn ($s) => [...$s, 'data' => array_map(fn ($i) => $s['data'][$i], $order)], $out),
            'truncated' => $truncated,
        ];
    }

    /** A day ('2026-11-14') as its bucket: the day, the Monday of its week, or its month ('2026-11'). */
    public function bucket(string $day, string $bucket): string
    {
        $day = substr($day, 0, 10);
        if ($bucket === 'month') {
            return substr($day, 0, 7);
        }
        if ($bucket === 'week') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);

            return $d ? $d->modify('monday this week')->format('Y-m-d') : $day;
        }

        return $day;
    }

    private function pick(mixed $a, mixed $b, string $how): mixed
    {
        if ($a === null) {
            return $b === null ? null : $b + 0;
        }
        if ($b === null) {
            return $a;
        }

        return $how === 'min' ? min($a, $b + 0) : max($a, $b + 0);
    }

    /** A field as the expression rows group by: a date by its day, anything else as it is. */
    public function groupExpression(string $key): string
    {
        $field = collect($this->report->normalizedFields())->firstWhere('key', $key);
        if (! $field || ! $field['group']) {
            throw new \InvalidArgumentException("'{$key}' is not a field the report can group by.");
        }
        $column = ReportRow::query()->getQuery()->getGrammar()->wrap(ReportRow::TABLE.'.'.$key);

        return $field['type'] === 'date' ? "DATE({$column})" : $column;
    }

    private function isDate(string $key): bool
    {
        return (collect($this->report->normalizedFields())->firstWhere('key', $key)['type'] ?? null) === 'date';
    }

    /** the quick tabs: All (every row the view matches without the tab's own filter) and each value's count. */
    public function counts(array $data): array
    {
        $quick = $this->report->normalizedQuick();
        if ($quick === null) {
            return Helpers::success(['field' => null, 'all' => 0, 'values' => []]);
        }
        $data = $this->validateData($data);
        $key = $quick['key'];
        $counts = $this->listCounts(ReportRow::over($this->report), $key, $data);
        $byValue = collect($counts['data'])->mapWithKeys(fn ($r) => [(string) $r['value'] => $r['count']]);

        $values = $quick['values'] ?? $byValue->keys()->filter(fn ($v) => $v !== '')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $without = $data;
        unset($without['filters'][$key]);
        $all = $this->scopedQuery(ReportRow::over($this->report), $without)->toBase()->getCountForPagination();

        return Helpers::success([
            'field' => $key,
            'all' => $all,
            'values' => array_map(fn ($v) => ['value' => (string) $v, 'count' => (int) ($byValue[(string) $v] ?? 0)], $values),
        ]);
    }

    /** The list's filter fields: the report's search, then each field (a short set of values as a select). */
    public function filterFields(): array
    {
        $fields = [['key' => 'search', 'label' => 'Search', 'type' => 'text']];
        foreach ($this->report->normalizedFields() as $f) {
            $field = ['key' => $f['key'], 'label' => $f['label'], 'type' => match ($f['type']) {
                'number', 'money' => 'number',
                'date' => 'date',
                default => 'text',
            }];
            if ($f['type'] === 'text' && $f['group']) {
                $options = $this->distinctValues($f['key']);
                if ($options !== null) {
                    $field['type'] = 'select';
                    $field['options'] = array_map(fn ($v) => ['value' => $v, 'label' => $v], $options);
                }
            }
            $fields[] = $field;
        }

        return $fields;
    }

    public function allRowsLimit(): int
    {
        return max(1, (int) SettingsModel::getSetting('report_all_rows_limit', self::ALL_ROWS_LIMIT));
    }

    /** At most ten values (a select offers a short fixed set), else null. @return list<string>|null */
    private function distinctValues(string $key): ?array
    {
        $column = ReportRow::TABLE.'.'.$key;
        $values = ReportRow::over($this->report)->toBase()->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->limit(11)->pluck($key)->map(fn ($v) => (string) $v)->all();

        return count($values) > 10 ? null : $values;
    }

    private function allowedSort(?string $sort): string
    {
        $allowed = array_column($this->report->normalizedSorts(), 'value');

        return in_array($sort, $allowed, true) ? $sort : $allowed[0];
    }

    /** The list contract's allowlists, read from the report instead of static properties. */
    protected function getStaticProperty(string $propertyName, $default = null)
    {
        return match ($propertyName) {
            'filterableFields' => $this->report->fieldKeys(),
            'sortableFields' => array_column($this->report->normalizedSorts(), 'value'),
            'searchableFields' => $this->report->searchable(),
            // The source is already scoped by its module (organization, locations); the subquery has no location column.
            'locationScopeDisabled' => true,
            'defaultListFilters', 'eagerLoadRelationships' => [],
            'unpaginatedAllowed' => true,
            default => $default,
        };
    }

    protected function validateData(array $data): array
    {
        $data['filters'] = $data['filters'] ?? [];
        $data['params'] = $data['params'] ?? [];

        return validator($data, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer', 'min:1'],
            'params.per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'params.sort' => ['nullable', 'string', 'max:64'],
            'params.order' => ['nullable', 'string', 'in:asc,desc'],
            'params.paginate' => ['nullable'],
            'aggs' => ['nullable', 'array'],
            'aggs.*' => ['nullable', 'string', 'in:sum,avg,count,min,max'],
            'group' => ['nullable', 'string', function ($a, $v, $fail) {
                if (! (collect($this->report->normalizedFields())->firstWhere('key', $v)['group'] ?? false)) {
                    $fail(__('Rows can be grouped only by a field the report groups by.'));
                }
            }],
            'group_values' => ['nullable', 'array', 'max:100'],
            'group_values.*' => ['nullable', 'string', 'max:255'],
            'group_counts' => ['nullable', 'boolean'],
        ])->validate();
    }
}
