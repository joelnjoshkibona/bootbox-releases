<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class MediaListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['original_name', 'extension', 'mime_type', 'size', 'file_path', 'disk', 'sha256', 'id', 'uuid', 'created_at', 'created_by_id'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'original_name', 'extension', 'mime_type', 'size', 'file_path', 'disk', 'sha256', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['creator', 'updater'];

    /** Kinds of file the Type filter offers, as mime prefixes / extensions (the UI's FileKind). */
    public const TYPE_MIME = [
        'image' => ['image/'],
        'pdf' => ['application/pdf'],
        'sheet' => ['text/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml'],
        'video' => ['video/'],
        'doc' => [],
    ];

    /**
     * Columns the `search` filter matches; a dotted entry searches a relation's column.
     */
    protected static array $searchableFields = ['original_name', 'extension', 'mime_type'];

    /**
     * The filter fields the list UI offers: `search` first, short fixed sets as
     * `select`, anything that grows as `select_paginated` over its module's /select endpoint.
     *
     * @return array<int, array<string, mixed>>
     */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => collect(array_keys(self::TYPE_MIME))->map(fn ($k) => ['value' => $k, 'label' => ucfirst($k)])->all()],
            ['key' => 'created_by_id', 'label' => 'Uploaded by', 'type' => 'select_paginated', 'module' => 'Users'],
            ['key' => 'size', 'label' => 'Size (bytes)', 'type' => 'number'],
            ['key' => 'created_at', 'label' => 'Uploaded', 'type' => 'date'],
        ];
    }

    /**
     * Get a paginated list of items
     *
     * @param  array  $data  Request data
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a delegation
     *                               service forcing a parent-record filter). Defaults to a fresh, unscoped
     *                               query when omitted — every existing caller keeps its current behavior.
     * @return array Paginated results
     */
    public function execute(array $data, bool $export = false, string $format = 'csv', ?Builder $query = null): mixed
    {
        // Initialize params array if not provided
        $data['params'] = $data['params'] ?? [];
        $data['filters'] = $data['filters'] ?? [];

        $validData = $this->validateData($data);

        if ($export) {
            return $this->export($validData, $format, $query);
        } else {
            return $this->process($validData, $query);
        }
    }

    /**
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a delegation
     *                               service forcing a parent-record filter). Defaults to a fresh, unscoped
     *                               query when omitted — every existing caller keeps its current behavior.
     */
    public function execute_bulkAction(array $data, ?Builder $query = null): array
    {
        return $this->processBulkAction($data, $query ?? MediaModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? MediaModel::query(), false, $format);
    }

    protected function formatDataForExport(array $data): array
    {
        return $data;
    }

    /**
     * Validate input data
     *
     * @param  array  $data  Request data
     * @return array Validated data
     */
    protected function validateData(array $data): array
    {
        return validator(
            $data,
            [
                'filters' => ['nullable', 'array'],
                'params' => ['nullable', 'array'],
                'params.page' => ['nullable', 'integer'],
                'params.per_page' => ['nullable', 'integer'],
                'params.sort' => ['nullable', 'string'],
                'params.order' => ['nullable', 'string'],
                'params.paginate' => ['nullable'],
            ]
        )->validate();
    }

    /**
     * Process the list request
     *
     * @param  array  $data  Validated request data
     * @param  Builder|null  $query  Base query, pre-scoped by a caller. Defaults to a
     *                               fresh, unscoped query when omitted.
     */
    protected function process(array $data, ?Builder $query = null): array
    {
        // Put your query object here.
        $processListQuery = $query ?? MediaModel::query();
        $data['filters'] = $this->applyTypeFilter($processListQuery, $data['filters'] ?? []);

        $data = $this->processListQuery($data, $processListQuery);

        return Helpers::success($data, 'Records fetched successfully');
    }

    /** The virtual `type` filter: file kinds (image|pdf|sheet|video|doc) matched on mime_type. Returns the other filters. */
    protected function applyTypeFilter(Builder $query, array $filters): array
    {
        $criteria = $filters['type'] ?? null;
        unset($filters['type']);
        if (! is_array($criteria) || ! isset($criteria['value'])) {
            return $filters;
        }
        $kinds = array_values(array_intersect((array) $criteria['value'], array_keys(self::TYPE_MIME)));
        if ($kinds === []) {
            return $filters;
        }
        $negate = in_array($criteria['operator'] ?? 'in', ['nin', 'neq'], true);
        $match = function (Builder $q) use ($kinds) {
            foreach ($kinds as $kind) {
                if ($kind === 'doc') {
                    $q->orWhere(function (Builder $o) {
                        foreach (array_merge(...array_values(array_filter(self::TYPE_MIME))) as $prefix) {
                            $o->where('mime_type', 'not like', $prefix.'%');
                        }
                    });

                    continue;
                }
                foreach (self::TYPE_MIME[$kind] as $prefix) {
                    $q->orWhere('mime_type', 'like', $prefix.'%');
                }
            }
        };
        $negate ? $query->whereNot($match) : $query->where($match);

        return $filters;
    }
}
