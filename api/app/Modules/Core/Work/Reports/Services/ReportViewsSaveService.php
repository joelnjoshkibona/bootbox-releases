<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\ReportViewsModel;
use App\Platform\Reports\Report;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Illuminate\Validation\Rule;

/**
 * Saves a report's view: a new one (no `view` in params) or the user's own (`view` = its uuid). The state is
 * checked against the report: only its fields, its groupable fields, its number fields and its sorts get in, so a view
 * can never ask the viewer for a column the report does not have. Making a view the default unsets the user's other
 * default for that report.
 *
 * params: `report` (the Report, required), `view` (ReportViewsModel to update, optional).
 */
final class ReportViewsSaveService extends BaseService
{
    public const CHART_TYPES = Report::CHART_TYPES;

    protected function rules(array $data, array $params): array
    {
        /** @var Report $report */
        $report = $params['report'];
        $fields = collect($report->normalizedFields());
        $keys = $fields->pluck('key')->all();
        $groupable = $fields->where('group', true)->pluck('key')->all();
        $numeric = $fields->whereIn('type', ['number', 'money'])->pluck('key')->all();
        $sorts = array_column($report->normalizedSorts(), 'value');
        $view = $params['view'] ?? null;

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique(ReportViewsModel::TABLE, 'name')
                ->where('report_key', $report->key())->where('user_id', $this->user())
                ->where('organization_id', $this->org())
                ->ignore($view?->id)],
            'shared' => ['boolean'],
            'is_default' => ['boolean'],
            'state' => ['required', 'array'],
            'state.cols' => ['required', 'array', 'min:1'],
            'state.cols.*' => ['string', Rule::in($keys)],
            'state.pinned' => ['present', 'array'],
            'state.pinned.*' => ['string', Rule::in($keys)],
            'state.aggs' => ['present', 'array'],
            'state.aggs.*' => ['nullable', 'string', Rule::in(['', ...Report::AGGREGATES])],
            'state.group' => ['nullable', 'string', Rule::in(['', ...$groupable])],
            'state.folded' => ['boolean'],
            'state.strip' => ['boolean'],
            'state.footer' => ['boolean'],
            'state.all' => ['boolean'],
            'state.show_chart' => ['boolean'],
            'state.filters' => ['present', 'array', 'max:40'],
            'state.sort' => ['nullable', 'string', Rule::in($sorts)],
            'state.order' => ['nullable', 'string', 'in:asc,desc'],
            'state.chart' => ['nullable', 'array'],
            'state.chart.type' => ['required_with:state.chart', 'string', Rule::in(self::CHART_TYPES)],
            'state.chart.x' => ['nullable', 'string', Rule::in(['', ...$groupable])],
            'state.chart.bucket' => ['nullable', 'string', 'in:day,week,month'],
            'state.chart.ys' => ['required_with:state.chart', 'array', 'max:5'],
            'state.chart.ys.*.key' => ['required', 'string', Rule::in($numeric)],
            'state.chart.ys.*.agg' => ['required', 'string', Rule::in(Report::AGGREGATES)],
            'state.chart.series' => ['nullable', 'string', Rule::in(['', ...$groupable])],
            'state.chart.top' => ['nullable', 'integer', 'min:0', 'max:50'],
            'state.chart.labels' => ['boolean'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var Report $report */
        $report = $params['report'];
        /** @var ReportViewsModel|null $view */
        $view = $params['view'] ?? null;
        $state = $valid['state'];
        $aggKeys = collect($report->normalizedFields())->whereIn('type', ['number', 'money'])->pluck('key')->all();
        foreach (array_keys($state['aggs']) as $k) {
            if (! in_array($k, $aggKeys, true)) {
                throw new ApplicationException(__('A total can only be chosen for a number column.'), ['state.aggs' => [__('\':column\' is not a number column of this report.', ['column' => $k])]]);
            }
        }
        $state['pinned'] = array_values(array_intersect($state['pinned'], $state['cols']));

        $values = [
            'name' => trim($valid['name']),
            'shared' => (bool) ($valid['shared'] ?? false),
            'is_default' => (bool) ($valid['is_default'] ?? false),
            'state' => $state,
        ];

        if ($view) {
            $view->update($values + ['updated_by_id' => $this->user()]);
        } else {
            $view = ReportViewsModel::create($values + ['report_key' => $report->key(), 'user_id' => $this->user(), 'created_by_id' => $this->user()]);
        }
        if ($view->is_default) {
            ReportViewsModel::query()->where('report_key', $report->key())->where('user_id', $this->user())
                ->whereKeyNot($view->getKey())->update(['is_default' => false]);
        }

        return $this->ok($view->fresh('user')->toView((int) $this->user()), $params['view'] ?? null ? 'View saved' : 'View created', $params['view'] ?? null ? 200 : 201);
    }
}
