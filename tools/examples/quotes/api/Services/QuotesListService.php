<?php

namespace App\Modules\Custom\Work\Quotes\Services;

use App\Modules\Custom\Work\Quotes\QuotesModel;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

/** The list contract: allowlisted filters and sorts, search, pages, counts and exports, in the user's organization. */
class QuotesListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['customer', 'quote_status_id', 'valid_until', 'number', 'created_at', 'uuid', 'id'];

    protected static array $sortableFields = ['created_at', 'valid_until', 'customer', 'number', 'total', 'id'];

    protected static array $searchableFields = ['customer', 'notes', 'number'];

    protected static array $eagerLoadRelationships = ['creator'];

    /** Batch mode: each key runs Quotes{Key}Service per row; empty until the module has one. */
    protected static array $bulkActions = [];

    /** The filters the list page offers; the first is always the search. */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'customer', 'label' => 'Customer', 'type' => 'text'],
            ['key' => 'quote_status_id', 'label' => 'Status', 'type' => 'select', 'options' => app(WorkflowStatuses::class)->rows('quote')->map(fn ($s) => ['value' => $s->id, 'label' => $s->label])->values()->all()],
            ['key' => 'valid_until', 'label' => 'Valid until', 'type' => 'date'],
            ['key' => 'created_at', 'label' => 'Created', 'type' => 'date'],
        ];
    }

    /** Batch mode over the ticked rows or All that match. */
    public function execute_bulkAction(array $data, ?Builder $query = null): array
    {
        return $this->processBulkAction($data, $query ?? QuotesModel::query());
    }

    public function execute(array $data, bool $export = false, string $format = 'csv', ?Builder $query = null): mixed
    {
        $valid = validator($data, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer'],
            'params.per_page' => ['nullable', 'integer'],
            'params.sort' => ['nullable', 'string'],
            'params.order' => ['nullable', 'string'],
        ])->validate() + ['filters' => [], 'params' => []];

        if ($export) {
            return $this->exportData($valid, $query ?? QuotesModel::query(), false, $format);
        }
        $rows = $this->processListQuery($valid, $query ?? QuotesModel::query());
        $rows['filterFields'] = $this->declaredFilterFields();

        return Helpers::success($rows, 'Records fetched successfully');
    }
}
