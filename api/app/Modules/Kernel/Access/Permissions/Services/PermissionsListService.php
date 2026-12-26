<?php

namespace App\Modules\Kernel\Access\Permissions\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Services\RolesInsights;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class PermissionsListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     *
     * Kept at the pre-regeneration width (includes description/updated_at)
     * rather than the newer, narrower id/uuid/created_at-only default —
     * the frontend filterFields UI below still advertises "description" as
     * a filter, and the permissions.e2e.js flow exercises it directly.
     */
    protected static array $filterableFields = ['name', 'title', 'module', 'description', 'created_at', 'updated_at', 'id', 'uuid'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['name', 'title', 'module', 'description', 'created_at', 'updated_at', 'id'];

    /**
     * Columns the `search` filter matches (the top bar's search): the name, the title and the module.
     */
    protected static array $searchableFields = ['name', 'title', 'module'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['creator', 'updater'];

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
        return $this->processBulkAction($data, $query ?? PermissionsModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? PermissionsModel::query(), false, $format);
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
     * Adds to each permission how many of the organization's roles grant it and how many of its users hold one of
     * those roles (as a main role or at a location), as the Permissions page shows them.
     */
    private function withHolders(array $rows): array
    {
        $insights = RolesInsights::make();
        $roles = RolesInsights::visible()->get(['id', 'permissions']);

        return array_map(function (array $row) use ($roles, $insights) {
            $granting = $roles->filter(fn (RolesModel $role) => in_array($row['name'] ?? null, (array) $role->permissions, true));
            $users = $granting->flatMap(fn (RolesModel $role) => $insights->holderIds($role))->unique();

            return $row + ['roles_count' => $granting->count(), 'users_count' => $users->count()];
        }, $rows);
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
        $processListQuery = $query ?? PermissionsModel::query();

        $data = $this->processListQuery($data, $processListQuery, true, fn (array $rows) => $this->withHolders($rows));

        // The filters the list offers: name, title, module, description and id.
        $data['filterFields'] = [
            [
                'key' => 'name',
                'label' => 'Name',
                'type' => 'text',
            ],
            [
                'key' => 'title',
                'label' => 'Title',
                'type' => 'text',
            ],
            [
                'key' => 'module',
                'label' => 'Module',
                'type' => 'text',
            ],
            [
                'key' => 'description',
                'label' => 'Description',
                'type' => 'text',
            ],
            [
                'key' => 'id',
                'label' => 'ID',
                'type' => 'text',
            ],
        ];

        return Helpers::success($data, 'Records fetched successfully');
    }
}
