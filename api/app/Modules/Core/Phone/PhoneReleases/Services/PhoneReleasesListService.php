<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class PhoneReleasesListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['version', 'version_code', 'apk_media_id', 'ota_media_id', 'is_active', 'is_mandatory', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'version', 'version_code', 'apk_media_id', 'ota_media_id', 'is_active', 'is_mandatory', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     *
     * apkMedia/otaMedia are required here: the list table reads file sizes
     * from the nested apk_media/ota_media objects (row.apk_media?.size),
     * not from a flat column — see PhoneReleasesList.vue.
     */
    protected static array $eagerLoadRelationships = ['creator', 'updater', 'apkMedia', 'otaMedia'];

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
        return $this->processBulkAction($data, $query ?? PhoneReleasesModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? PhoneReleasesModel::query(), false, $format);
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
        $processListQuery = $query ?? PhoneReleasesModel::query();

        $data = $this->processListQuery($data, $processListQuery);

        // Filter fields define the available filters in the frontend list UI.
        // Each entry supports: key (field name), label, type (text|number|date|select|boolean)
        // For 'select' type, include 'options' with an id/name query.
        // Example:
        // $data['filterFields'] = [
        //     ['key' => 'name', 'label' => 'Name', 'type' => 'text'],
        //     ['key' => 'status_id', 'label' => 'Status', 'type' => 'select',
        //      'options' => \App\Modules\Kernel\Content\Statuses\StatusesModel::query()->select(['id', 'name'])->get()],
        //     ['key' => 'created_at', 'label' => 'Created At', 'type' => 'date'],
        // ];
        $data['filterFields'] = [[
            'key' => 'version',
            'label' => 'Version',
            'type' => 'text',
        ],
            [
                'key' => 'version_code',
                'label' => 'Version Code',
                'type' => 'number',
            ],
            [
                'key' => 'apk_media_id',
                'label' => 'Apk Media',
                // NOTE: the generator's isForeignKey() fallback treats any
                // `_id`-suffixed column as FK-shaped and would normally emit
                // 'select_paginated' here. That control needs a live
                // 'api_endpoint' to query (see DataTableFilter.vue /
                // ApiSelect2), which was never populated -- confirmed live
                // (2026-08-08) as an uncaught CORS/network failure against a
                // bare, module-less '/select' base URL. Unlike a genuinely
                // wireable FK, MediaModel also has no 'name' column for
                // SelectController's default query to search/display by, so
                // pointing this at '/select/Media' wouldn't render usable
                // options anyway. Hand-corrected to 'number', matching
                // WardsListService's district_id/region_id precedent for the
                // same root cause. Re-apply this correction if PhoneReleases
                // is regenerated again (module.json's filterFields isn't in
                // mergePersistedFields()'s preserved-key list, so a fresh
                // --force will reintroduce 'select_paginated' here).
                'type' => 'number',
            ],
            [
                'key' => 'ota_media_id',
                'label' => 'Ota Media',
                // Same root cause and fix as apk_media_id above.
                'type' => 'number',
            ],
            [
                'key' => 'is_active',
                'label' => 'Is Active',
                'type' => 'select',
                'options' => [[
                    'name' => 'Yes',
                    'id' => '1',
                ], [
                    'name' => 'No',
                    'id' => '0',
                ]],
            ],
            [
                'key' => 'is_mandatory',
                'label' => 'Is Mandatory',
                'type' => 'select',
                'options' => [[
                    'name' => 'Yes',
                    'id' => '1',
                ], [
                    'name' => 'No',
                    'id' => '0',
                ]],
            ],
            [
                'key' => 'id',
                'label' => 'ID',
                'type' => 'text',
            ],
            [
                'key' => 'uuid',
                'label' => 'UUID',
                'type' => 'text',
            ],
            [
                'key' => 'created_at',
                'label' => 'Created At',
                'type' => 'date',
            ]];

        return Helpers::success($data, 'Records fetched successfully');
    }
}
