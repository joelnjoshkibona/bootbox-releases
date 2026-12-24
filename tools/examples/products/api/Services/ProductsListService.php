<?php

namespace App\Modules\Custom\Work\Products\Services;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

/** The list contract: allowlisted filters and sorts, search, pages, counts and exports, in the user's organization. */
class ProductsListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['name', 'sku', 'price', 'created_at', 'uuid', 'id'];

    protected static array $sortableFields = ['created_at', 'name', 'id'];

    protected static array $searchableFields = ['name'];

    protected static array $eagerLoadRelationships = ['creator'];

    /** Batch mode: each key runs Products{Key}Service per row; empty until the module has one. */
    protected static array $bulkActions = [];

    /** The filters the list page offers; the first is always the search. */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'name', 'label' => 'Name', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'price', 'label' => 'Price', 'type' => 'number'],
            ['key' => 'created_at', 'label' => 'Created', 'type' => 'date'],
        ];
    }

    /** Batch mode over the ticked rows or All that match. */
    public function execute_bulkAction(array $data, ?Builder $query = null): array
    {
        return $this->processBulkAction($data, $query ?? ProductsModel::query());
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
            return $this->exportData($valid, $query ?? ProductsModel::query(), false, $format);
        }
        $rows = $this->processListQuery($valid, $query ?? ProductsModel::query());
        $rows['filterFields'] = $this->declaredFilterFields();

        return Helpers::success($rows, 'Records fetched successfully');
    }
}
