<?php

namespace App\Platform\Services;

use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Platform\Actions\ActionApprovals;
use App\Platform\Actions\ActionGate;
use App\Platform\Actions\ModuleActions;
use App\Platform\Actions\PendingBatch;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\BatchOutcome;
use App\Platform\Support\Export\ListExport;
use App\Platform\Support\Helpers;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Trait ListServiceTrait
 *
 * This trait provides common functionality for list services:
 * - Filtering (including relationships)
 * - Sorting (including relationships)
 * - Pagination
 * - Exporting
 */
trait ListServiceTrait
{
    /**
     * List of supported filter operators and their corresponding database operations
     */
    protected static array $operators = [
        'eq' => '=',          // Equal
        'neq' => '!=',        // Not Equal
        'gt' => '>',          // Greater Than
        'gte' => '>=',        // Greater Than or Equal
        'lt' => '<',          // Less Than
        'lte' => '<=',        // Less Than or Equal
        'in' => 'in',         // In Array
        'nin' => 'not_in',    // Not In Array
        'contains' => 'like', // Contains (like)
        'begins' => 'like',   // Begins With
        'ends' => 'like',     // Ends With
        'between' => 'between', // Between Two Values
        'null' => 'null',     // Is Null
        'not_null' => 'not_null', // Is Not Null
    ];

    // =========================================================================
    // BULK ACTIONS
    // =========================================================================

    /**
     * Convention: to enable bulk actions a ListService declares:
     *
     *   protected static array $bulkActions = ['activate', 'deactivate'];
     *
     * Each action key must correspond to a service class whose suffix is the
     * PascalCase of the key, e.g. "activate" → UsersActivateService, called once
     * per row as execute($context, ['uuid' => $uuid]). A row the action cannot
     * apply to throws (ApplicationException / ValidationException / any
     * exception): that row is skipped with the message as its reason, never an
     * error for the whole batch.
     *
     * An action that needs a permission beyond Module.bulkAction names it:
     *
     *   protected static array $bulkActionPermissions = ['reinvite' => 'Users.resendInvitation'];
     *
     * Route (auto-registered by generator):
     *   Route::middleware(['auth:sanctum', 'permission:Module.bulkAction'])
     *       ->post('/module/bulk-action', [ModuleController::class, 'bulkAction']);
     *
     * Modes:
     *   mode=ids    — "ids" array required (the ticked rows).
     *   mode=filter — "filters" (the list's own filters, search included; the
     *                 older { filter: { filters } } shape is still read). Needs
     *                 a base query from execute_bulkAction():
     *
     *     public function execute_bulkAction(array $data): array {
     *         return $this->processBulkAction($data, ModuleModel::query());
     *     }
     *
     * The server fixes the set of rows when it starts. Up to BULK_NOW_LIMIT
     * (100) ticked rows are done at once: 200 { done, skipped: [{ uuid, label,
     * reason }] } plus the BatchOutcome fields. All that match (mode=filter), or
     * more than 100 rows, run as a background job when one can be started
     * (App\Platform\Services\BulkRuns is bound): 202 with the run.
     *
     * Backwards compat: requests without "mode" default to mode=ids.
     *
     * Hard cap: MAX_BULK_BATCH_SIZE (default 1000) rows done at once when no
     * background job can be started. Override per-module:
     *   protected static int $maxBulkBatchSize = 500;
     */
    protected const MAX_BULK_BATCH_SIZE = 1000;

    /** more rows than this, or All that match, run as a background job. */
    public const BULK_NOW_LIMIT = 100;

    /** Set while a background run does the rows itself (BulkRuns), so it never hands them on again. */
    protected bool $bulkInBackground = false;

    public function getBulkActions(): array
    {
        // and the module's declared actions marked "bulk"
        return array_values(array_unique([...(static::$bulkActions ?? []), ...$this->declaredBulkActions()]));
    }

    /** @return list<string> */
    private function declaredBulkActions(): array
    {
        [$module] = ModuleActions::keyOf(static::class);

        return isset(ModuleRegistry::enabled()[$module]) ? ModuleActions::bulk($module) : [];
    }

    /** The background run doing a batch calls this before execute_bulkAction(): every row is done here, at once. */
    public function runningInBackground(): static
    {
        $this->bulkInBackground = true;

        return $this;
    }

    /**
     * Process a bulk action request.
     *
     * mode=ids payload:
     *   { action: string, mode?: 'ids', ids: string[], context?: array }
     *
     * mode=filter payload:
     *   { action: string, mode: 'filter', filters: array,
     *     exclude_ids?: string[], context?: array }
     *
     * Returns BatchOutcome (plus done and skipped) wrapped in Helpers::success(), 200; or 202 with a background run.
     *
     * @param  array  $data  Request payload.
     * @param  Builder|null  $query  Base query for filter-mode (caller must supply).
     */
    public function processBulkAction(array $data, ?Builder $query = null): array
    {
        $validActions = $this->getBulkActions();

        if (empty($validActions)) {
            return Helpers::error(__('messages.bulk_disabled'), 422);
        }

        if (empty($data['action']) || ! is_string($data['action'])) {
            return Helpers::error(__('messages.action_required'), 422);
        }

        $action = $data['action'];

        if (! in_array($action, $validActions, true)) {
            return Helpers::error(
                "Action '{$action}' is not allowed. Allowed: ".implode(', ', $validActions).'.',
                422
            );
        }

        $permission = ($this->getStaticProperty('bulkActionPermissions', []) ?? [])[$action]
            ?? (in_array($action, $this->declaredBulkActions(), true) ? ModuleActions::keyOf(static::class)[0].".{$action}" : null);
        if ($permission && ! Gate::allows('permission', [$permission])) {
            return Helpers::error(__('You do not have the required permission: :permission', ['permission' => $permission]), 403);
        }

        $mode = $data['mode'] ?? 'ids';

        if (! in_array($mode, ['ids', 'filter'], true)) {
            return Helpers::error(
                "Invalid mode '{$mode}'. Must be 'ids' or 'filter'.",
                422
            );
        }

        $context = is_array($data['context'] ?? null) ? $data['context'] : [];

        if ($mode === 'ids') {
            if (empty($data['ids']) || ! is_array($data['ids'])) {
                return Helpers::error(__('messages.ids_mode_required'), 422);
            }
            $ids = array_values(array_unique(array_map('strval', $data['ids'])));

            // When a caller injects a scoped $query (a delegation forcing a
            // parent-record filter), mode=ids must be intersected against it
            // too, not just mode=filter — otherwise a caller holding only the
            // delegation's own scoped permission (e.g. Locations.
            // Tasks.bulkAction, deliberately not Tasks.
            // bulkAction) could send mode=ids with any record's uuid
            // system-wide and it would still execute, defeating the entire
            // point of the delegation's independent, scoped permission.
            // No-op for the standalone case, which always passes an unscoped
            // {Module}Model::query().
            if ($query !== null) {
                // Record scope seam: mode=ids now goes through the same
                // record-level location scope as view/edit/delete, not just
                // the caller's own query intersection -- otherwise a
                // location-bearing module's bulk action would let a user
                // dispatch it against a uuid outside their assigned
                // locations, even though that same uuid already 404s
                // through every single-record endpoint.
                $ids = app(LocationContextService::class)->applyRecordScope(
                    clone $query,
                    null,
                    (bool) $this->getStaticProperty('locationScopeIncludesNull', false),
                )->whereIn('uuid', $ids)->pluck('uuid')->toArray();

                if (empty($ids)) {
                    return Helpers::error(
                        'None of the provided ids are within this scope.',
                        422
                    );
                }
            }
        } else {
            if ($query === null) {
                return Helpers::error(
                    'Filter-mode bulk dispatch requires the calling module to pass a base query. '.
                    'Add an `execute_bulkAction(array $data)` wrapper that passes `ModuleModel::query()`.',
                    422
                );
            }

            // Batch mode sends { filters }; the older shape was { filter: { filters } }.
            $filters = $data['filters'] ?? (is_array($data['filter'] ?? null) ? ($data['filter']['filters'] ?? []) : null);
            if (! is_array($filters)) {
                return Helpers::error(__('messages.filter_mode_required'), 422);
            }

            $scoped = app(LocationContextService::class)->applyRecordScope(
                clone $query,
                null,
                (bool) $this->getStaticProperty('locationScopeIncludesNull', false),
            );
            $this->applyBulkFilters($scoped, $filters, is_array($data['filter'] ?? null) ? $data['filter'] : []);
            $ids = $scoped->select($scoped->getModel()->qualifyColumn('uuid'))->pluck('uuid')->map(fn ($u) => (string) $u)->all();

            $excludeIds = $data['exclude_ids'] ?? [];
            if (! empty($excludeIds) && is_array($excludeIds)) {
                $ids = array_values(array_diff($ids, $excludeIds));
            }

            if (empty($ids)) {
                return Helpers::error(
                    'No records matched the provided filter (after exclusions).',
                    422
                );
            }
        }

        $serviceClass = $this->bulkServiceClass($action);
        if (is_array($serviceClass)) {
            return $serviceClass;
        }

        // an action that waits for approval: the batch is one request, decided as a whole
        if (! $this->bulkInBackground && ($held = $this->askForBatch($action, $ids, $context, $permission, $query, is_string($data['label'] ?? null) ? mb_substr($data['label'], 0, 120) : null)) !== null) {
            return $held;
        }

        // All that match, or more than 100 rows, run in the background with their own page.
        if (! $this->bulkInBackground && ($mode === 'filter' || count($ids) > static::BULK_NOW_LIMIT) && app()->bound(BulkRuns::class)) {
            $run = app(BulkRuns::class)->start(static::class, $action, $ids, $context, [
                'mode' => $mode,
                'label' => is_string($data['label'] ?? null) ? mb_substr($data['label'], 0, 120) : null,
            ]);

            return Helpers::success($run, __('messages.bulk_started'), 202);
        }

        $cap = (int) ($this->getStaticProperty('maxBulkBatchSize') ?? static::MAX_BULK_BATCH_SIZE);

        if (! $this->bulkInBackground && count($ids) > $cap) {
            return Helpers::error(
                __('At most :max records can be changed at once. Refine your filter or select fewer.', ['max' => $cap]),
                422
            );
        }

        $outcome = $this->runBulkRows($serviceClass, $ids, $context, $query);
        $outcome->mode = $mode;

        return Helpers::success(
            $outcome->toArray() + ['done' => $outcome->succeeded_count, 'skipped' => $this->bulkSkipped($outcome, $query)],
            "Bulk action '{$action}' completed: {$outcome->succeeded_count} succeeded, {$outcome->failed_count} failed.",
            200
        );
    }

    /**
     * The answer of a batch whose action waits for approval (ActionApprovals::batch), or null when none of its rows does.
     * Rows the action cannot apply to are left out now, each with why.
     */
    private function askForBatch(string $action, array $ids, array $context, ?string $permission, ?Builder $query, ?string $label): ?array
    {
        $approvals = app(ActionApprovals::class);
        [$module] = ModuleActions::keyOf(static::class);
        if ($query === null || Auth::id() === null || ! in_array("{$module}.{$action}", $approvals->waiting(), true)) {
            return null;
        }
        $model = $query->getModel();
        $labels = $this->bulkRowLabels($ids, $query);
        $declared = isset(ModuleActions::of($module)[$action]);
        [$rows, $leftOut, $places, $sample] = [[], [], [], null];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($model->newQueryWithoutScopes()->whereIn('uuid', $chunk)->get()->sortBy(fn (Model $r) => array_search($r->getAttribute('uuid'), $chunk, true)) as $record) {
                $name = $labels[$record->getAttribute('uuid')] ?? (string) $record->getAttribute('uuid');
                if ($declared && ($why = ModuleActions::refusal($module, $action, $record)) !== null) {
                    $leftOut[] = ['label' => $name, 'reason' => $why];

                    continue;
                }
                $sample ??= ActionGate::holds($module, $action, $record) ? $record : null;
                $places[(string) $record->getAttribute($model->getTable() === 'locations' ? 'id' : 'location_id')] = true;
                $rows[] = ['label' => $name, 'uuid' => (string) $record->getAttribute('uuid'), 'id' => (int) $record->getKey()];
            }
        }
        if ($rows !== [] && $sample === null) {
            return null; // no row of it waits
        }
        if ($rows === []) {
            return Helpers::error(__('There is nothing to ask for: :record: :reason', ['record' => $leftOut[0]['label'], 'reason' => $leftOut[0]['reason']]), 422, ['skipped' => $leftOut]);
        }
        $place = count($places) === 1 ? (string) array_key_first($places) : '';

        return $approvals->batch(new PendingBatch($module, [$action], count($rows).' records', $rows, $leftOut,
            $place === '' ? null : (int) $place, array_values(array_filter(["{$module}.bulkAction", $permission])),
            ['kind' => 'bulk', 'list_service' => static::class, 'action' => $action, 'context' => $context, 'label' => $label], $sample));
    }

    /**
     * The rows "All that match" means: the list's own filters (search included), defaults and location scope.
     * A list service whose process() reads filters of its own overrides this so the batch matches what the list shows.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $extra  location_filter and the like, from the older { filter: {...} } shape
     */
    protected function applyBulkFilters(Builder $query, array $filters, array $extra = []): void
    {
        $this->applyListScope($query, ['filters' => $filters] + $extra);
    }

    /** @return class-string|array The action's service class, or an error response. */
    private function bulkServiceClass(string $action): string|array
    {
        $serviceClass = preg_replace('/ListService$/', Str::studly($action).'Service', static::class);

        if (! class_exists($serviceClass)) {
            return Helpers::error("No service class found for action '{$action}'. Expected: {$serviceClass}.", 422);
        }
        if (! method_exists($serviceClass, 'execute')) {
            return Helpers::error("Service class {$serviceClass} does not implement execute().", 422);
        }

        return $serviceClass;
    }

    /** Each row in its own transaction: one that fails is rolled back and recorded with its reason. */
    private function runBulkRows(string $serviceClass, array $ids, array $context, ?Builder $query): BatchOutcome
    {
        $outcome = new BatchOutcome;

        foreach ($ids as $id) {
            DB::beginTransaction();
            try {
                $result = app($serviceClass)->execute($context, ['uuid' => $id]);
                // A service that answers with an error array (Helpers::error) did not do the row.
                if (is_array($result) && ($result['status'] ?? true) === false) {
                    DB::rollBack();
                    $outcome->recordFailure($id, (string) ($result['message'] ?? 'Not done'));

                    continue;
                }
                DB::commit();
                $outcome->recordSuccess($id);
            } catch (ValidationException $e) {
                DB::rollBack();
                $messages = collect($e->errors())->flatten()->all();
                $outcome->recordFailure($id, $messages);
            } catch (\Exception $e) {
                DB::rollBack();
                $outcome->recordFailure($id, $e->getMessage());
            }
        }

        return $outcome;
    }

    /**
     * The skipped rows as users read them: each with its label and the reason.
     *
     * @return list<array{uuid: string, label: string, reason: string}>
     */
    private function bulkSkipped(BatchOutcome $outcome, ?Builder $query): array
    {
        if (! $outcome->failed) {
            return [];
        }
        $labels = $this->bulkRowLabels(array_column($outcome->failed, 'id'), $query);

        return array_map(fn ($f) => [
            'uuid' => (string) $f['id'],
            'label' => $labels[(string) $f['id']] ?? (string) $f['id'],
            'reason' => implode(' ', $f['errors']),
        ], $outcome->failed);
    }

    /**
     * How a row is named in a batch result: its name, title, label, number or code, else its uuid. Override for
     * something better.
     *
     * @param  list<string>  $uuids
     * @return array<string, string>
     */
    protected function bulkRowLabels(array $uuids, ?Builder $query): array
    {
        if (! $query) {
            return [];
        }
        $model = $query->getModel();
        $table = $model->getTable();
        foreach (['name', 'title', 'label', 'number', 'code'] as $col) {
            if (Schema::connection($model->getConnectionName())->hasColumn($table, $col)) {
                return $model->newQueryWithoutScopes()->whereIn('uuid', $uuids)->pluck($col, 'uuid')->map(fn ($v) => (string) $v)->all();
            }
        }

        return [];
    }

    // =========================================================================
    // LIST QUERY
    // =========================================================================

    /**
     * Process the list request with filters, sorting and pagination
     */
    protected function processListQuery(
        array $data,
        Builder $query,
        ?bool $paginate = true,
        ?callable $enrich = null,
    ): Collection|array {
        // Apply eager loading for relationships if needed
        // This ensures related data is included in the response
        $eagerLoadRelationships = $this->getStaticProperty('eagerLoadRelationships', []);
        if (! empty($eagerLoadRelationships)) {
            $query->with($eagerLoadRelationships);
        }

        // Apply filters if any
        $data['filters'] = $data['filters'] ?? [];

        // Allowlisted filters, $defaultListFilters (user-override-wins, see
        // CONVENTIONS §20.1) and location filtering, in that order -- the
        // same scope scopedQuery()/listCounts() reuse. See CONVENTIONS §20.5.
        $this->applyListScope($query, $data);

        // Set default pagination and sorting parameters
        $data['params']['page'] = $data['params']['page'] ?? 1;
        $data['params']['per_page'] = isset($data['params']['per_page']) ? min($data['params']['per_page'], 100) : 20;
        $data['params']['sort'] = $data['params']['sort'] ?? 'created_at';
        $data['params']['order'] = $data['params']['order'] ?? 'desc';

        // Get sorting parameters from nested params structure
        $params = $data['params'] ?? [];
        $sortableFields = $this->getStaticProperty('sortableFields', []);
        // Same $hidden guard as applyFilters() above -- Users.list holders
        // could otherwise sort by password and infer ordering information
        // about the hash even without filtering by it directly.
        $sortField = (in_array($params['sort'], $sortableFields) && ! in_array($params['sort'], $query->getModel()->getHidden(), true)) ? $params['sort'] : 'created_at';
        $sortOrder = in_array($params['order'], ['asc', 'desc']) ? $params['order'] : 'desc';

        // Apply sorting (supports relationship sorting)
        $this->applySorting($query, $sortField, $sortOrder);

        // Export mode (ListExport::run): every matching row, in chunks, through the list's own enricher, to the
        // export's sink; no page is taken and no rows are returned.
        if (ListExport::active()) {
            ListExport::each($query, fn (array $rows) => $this->applyListEnricher($enrich, $rows, $data));

            return ['data' => [], 'meta' => [], 'filters' => $data['filters'], 'params' => $data['params']];
        }

        // Support params[paginate]=false to return all results without pagination -- unless the list service declares
        // `protected static bool $unpaginatedAllowed = false;` (a ledger of 100k rows is never sent whole).
        $noPaginate = (bool) $this->getStaticProperty('unpaginatedAllowed', true)
            && isset($params['paginate']) && ($params['paginate'] === 'false' || $params['paginate'] === false || $params['paginate'] === '0');

        if ($paginate && ! $noPaginate) {
            // Get pagination parameters from nested params structure
            $perPage = $params['per_page'] ?? 15;
            $page = $params['page'] ?? 1;

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            // Get location filter info for response
            // Try to get from data array first, then from request query parameters
            $request = request();
            $locationFilter = $data['location_filter']
                ?? $request->query('location_filter')
                ?? 'consolidated';

            // Handle array of location IDs
            $locationIds = [];
            if (is_array($locationFilter)) {
                $locationIds = array_map('intval', array_filter($locationFilter));
            } else {
                // Check for location_filter[] array parameter from query string
                $locationFilterArray = $request->query('location_filter', []);
                if (is_array($locationFilterArray) && ! empty($locationFilterArray)) {
                    $locationIds = array_map('intval', array_filter($locationFilterArray));
                } elseif ($locationFilter !== 'consolidated' && $locationFilter !== null && $locationFilter !== '') {
                    $locationIds = [(int) $locationFilter];
                }
            }

            $includeDescendants = isset($data['include_descendants'])
                ? (bool) $data['include_descendants']
                : ($request->has('include_descendants')
                    ? (bool) $request->query('include_descendants', true)
                    : true);
            $maxLevel = $data['max_level']
                ?? $request->query('max_level')
                ?? null;

            $response = [
                'data' => $this->applyListEnricher($enrich, $paginator->getCollection()->toArray(), $data),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'from' => $paginator->firstItem(),
                    'last_page' => $paginator->lastPage(),
                    'path' => $paginator->path(),
                    'per_page' => $paginator->perPage(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ],
                'filters' => $data['filters'],
                'params' => $data['params'],
                'location_filter' => [
                    'location_ids' => $locationIds,
                    'location_id' => count($locationIds) === 1 ? $locationIds[0] : null, // Backward compatibility
                    'mode' => (empty($locationIds) || $locationFilter === 'consolidated') ? 'consolidated' : 'specific',
                    'include_descendants' => (bool) $includeDescendants,
                    'max_level' => $maxLevel !== null ? (int) $maxLevel : null,
                ],
                ...$this->filterFieldsResponse(),
            ];

            return $response;
        } elseif ($noPaginate) {
            // Return all results without pagination but with consistent structure
            $allResults = $query->get();

            return [
                'data' => $this->applyListEnricher($enrich, $allResults->toArray(), $data),
                'meta' => [
                    'current_page' => 1,
                    'from' => 1,
                    'last_page' => 1,
                    'path' => request()->url(),
                    'per_page' => $allResults->count(),
                    'to' => $allResults->count(),
                    'total' => $allResults->count(),
                ],
                'filters' => $data['filters'] ?? [],
                'params' => $data['params'] ?? [],
                ...$this->filterFieldsResponse(),
            ];
        }

        return $query->get();
    }

    /** `['filterFields' => [...]]` when the list service declares them, else nothing. */
    private function filterFieldsResponse(): array
    {
        $fields = $this->declaredFilterFields();

        return $fields === null ? [] : ['filterFields' => $fields];
    }

    // =========================================================================
    // C-a FRAMEWORK HELPERS — $defaultListFilters
    // See CONVENTIONS §20 for the full contract.
    // =========================================================================

    /**
     * Apply $defaultListFilters — defaults declared on the ListService that fire
     * only when the user has NOT explicitly supplied a filter on that key.
     *
     * USER-OVERRIDE-WINS RULE (hard invariant):
     *   If $data['filters'] already contains the key, the default is skipped entirely.
     *   The user's filter is the sole authority for that column.
     *
     * Each entry in $defaultListFilters must be an associative array with shape:
     *   ['operator' => string, 'value' => mixed]
     *
     * Supported operators are the same set as $operators (eq, neq, in, nin, etc.).
     * The filter is applied directly via applyFilter() on the main query.
     *
     * Example declaration on a module's ListService:
     *   protected static array $defaultListFilters = [
     *       'document_status_id' => ['operator' => 'neq', 'value' => DocumentStatusesModel::DRAFT],
     *   ];
     *
     * If no $defaultListFilters is declared on the ListService, this method is a no-op.
     *
     * @param  Builder  $query  The query builder instance (already has user filters applied)
     * @param  array  $userFilters  The filters the user explicitly supplied (from $data['filters'])
     */
    protected function applyDefaultListFilters(Builder $query, array $userFilters): void
    {
        $defaultFilters = $this->getStaticProperty('defaultListFilters', []);

        if (empty($defaultFilters)) {
            return;
        }

        foreach ($defaultFilters as $column => $criteria) {
            // USER-OVERRIDE-WINS: if user supplied ANY filter on this key, skip the default.
            if (array_key_exists($column, $userFilters)) {
                continue;
            }

            if (! isset($criteria['operator']) || ! array_key_exists('value', $criteria)) {
                continue;
            }

            $operator = $criteria['operator'];
            $value = $criteria['value'];

            if (! isset(self::$operators[$operator])) {
                continue;
            }

            $this->applyFilter($query, $column, $operator, $value);
        }
    }

    // =========================================================================
    // C-b VIEW SEAMS — scopedQuery, listCounts, row enrichers. See CONVENTIONS §20.5.
    // =========================================================================

    /**
     * Apply the exact scope processListQuery() applies before sort/pagination:
     * allowlisted filters, $defaultListFilters (user-override-wins), and
     * location filtering including this class's own override. $treatAsUserFiltered
     * marks keys that must be excluded from the $defaultListFilters check even
     * though the caller did not literally pass them as a user filter (used by
     * listCounts() to drop the counted field's own default without disabling
     * every other default).
     */
    protected function applyListScope(Builder $query, array $data, array $treatAsUserFiltered = []): void
    {
        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
        if (count($filters) > 0) {
            $this->applyFilters($query, $filters, $this->getStaticProperty('filterableFields', []));
        }
        $this->applyDefaultListFilters($query, $filters + array_fill_keys($treatAsUserFiltered, true));
        $this->applyLocationFiltering($query, $data);
    }

    /**
     * The exact rows this list would return before sort/pagination -- filters
     * (allowlisted), $defaultListFilters, location scope including this
     * class's own overrides. Mutates and returns $query. Conditions a
     * hand-written process() adds on top of processListQuery() are NOT
     * included here -- this is the generated list's own scope only.
     */
    public function scopedQuery(Builder $query, array $data = []): Builder
    {
        $this->applyListScope($query, $data);

        return $query;
    }

    /**
     * Add fields to the rows of a list page or export, without the wrapper
     * service re-walking $result['data']['data'] by hand and without the
     * enrichment vanishing from exports (a wrapper post-processing only the
     * list response never touched the export path at all). Narrow rows with
     * the pre-scoped $query, not in the enricher -- pagination meta is
     * already computed by the time this runs.
     */
    protected function applyListEnricher(?callable $enrich, array $rows, array $data): array
    {
        if ($enrich === null) {
            return $rows;
        }

        $out = $enrich($rows, $data);

        if (! is_array($out) || count($out) !== count($rows)) {
            throw new \LogicException(
                'A list enricher must return one row per input row (got '
                .(is_array($out) ? count($out) : gettype($out)).' for '.count($rows).'). '
                .'Narrow rows with the pre-scoped query, not in the enricher: pagination meta is already computed.'
            );
        }

        return $out;
    }

    /**
     * Hard cap on how many distinct groups listCounts() will ever return --
     * a high-cardinality field (e.g. a free-text column mistakenly marked
     * filterable) would otherwise return one row per distinct value.
     */
    protected const LIST_COUNTS_MAX_GROUPS = 50;

    /**
     * Fields listCounts() may group by: the allowlist minus dotted
     * (relationship/external-table) columns minus anything the model itself
     * declares $hidden -- the same rule applyFilters()/the sort branch
     * already enforce for filtering/sorting a hidden column.
     */
    public function countableFields(Builder $query): array
    {
        $hidden = $query->getModel()->getHidden();

        return array_values(array_filter(
            $this->getStaticProperty('filterableFields', []),
            fn ($f) => is_string($f) && $f !== '' && ! str_contains($f, '.') && ! in_array($f, $hidden, true)
        ));
    }

    /**
     * Grouped counts of $field under the exact scope this list applies --
     * "what would the list hold if I picked this value": the counted
     * field's own filter and its own $defaultListFilters entry are dropped
     * (a caller cannot even see the other groups otherwise), everything
     * else the list applies (other filters, other defaults, location
     * scope) stays. toBase() keeps accessors/$appends out of the query.
     */
    public function listCounts(Builder $query, string $field, array $data = []): array
    {
        if (! in_array($field, $this->countableFields($query), true)) {
            throw new \InvalidArgumentException("'{$field}' is not a countable field of ".static::class);
        }

        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
        unset($filters[$field]);
        $data['filters'] = $filters;
        $this->applyListScope($query, $data, [$field]);

        $column = $query->getModel()->qualifyColumn($field);
        $rows = $query->withoutEagerLoads()->reorder()
            ->select($column.' as value')->selectRaw('COUNT(*) as aggregate')
            ->groupBy($column)->orderByDesc('aggregate')->orderBy($column)
            ->limit(static::LIST_COUNTS_MAX_GROUPS + 1)
            ->toBase()->get();

        return [
            'data' => $rows->take(static::LIST_COUNTS_MAX_GROUPS)
                ->map(fn ($r) => ['value' => $r->value, 'count' => (int) $r->aggregate])->values()->all(),
            'meta' => [
                'field' => $field,
                'capped' => $rows->count() > static::LIST_COUNTS_MAX_GROUPS,
                'max_groups' => static::LIST_COUNTS_MAX_GROUPS,
            ],
        ];
    }

    /**
     * Apply filters to the query, including relationship filters
     *
     * @param  Builder  $query  The query builder instance
     * @param  array  $filters  Array or object of filter criteria
     */
    protected function applyFilters(Builder $query, $filters, $filterableFields): void
    {
        // Handle the new object-based filter structure where columns are keys
        foreach ($filters as $column => $criteria) {
            if (is_array($criteria) && isset($criteria['operator']) && array_key_exists('value', $criteria)) {
                $operator = $criteria['operator'];
                $value = $criteria['value'];
            } elseif (! is_array($criteria)) {
                // Flat {column: value} shape -- degrade to an implicit
                // equality filter instead of silently ignoring it. A caller
                // sending the wrong filter shape used to get every row back
                // unfiltered with no error at all, indistinguishable from a
                // genuinely unfiltered request.
                $operator = 'eq';
                $value = $criteria;
            } else {
                continue;
            }

            // every module list has a `search` filter, a free-text match over the columns the
            // module lists in $searchableFields (a dotted entry searches a relation's column).
            if ($column === 'search') {
                $this->applySearchFilter($query, $value);

                continue;
            }

            // Skip if operator is not supported, column is not filterable, or
            // the model itself declares it $hidden -- a module's own
            // $filterableFields can still name a hidden column (e.g. Users'
            // password), and Users.list holders could recover a bcrypt hash
            // prefix by prefix via the `begins` operator otherwise. $hidden
            // is the final word regardless of what $filterableFields says,
            // with no per-module edit needed (plan 032 relies on this).
            if (! isset(self::$operators[$operator]) || ! in_array($column, $filterableFields ?? []) || in_array($column, $query->getModel()->getHidden(), true)) {
                continue;
            }

            // a location filter with `below` also matches every descendant (location_closures).
            if (! empty($criteria['below']) && in_array($operator, ['eq', 'in'], true) && in_array($column, $this->locationFilterKeys(), true)) {
                $value = $this->withDescendantLocations($value);
                $operator = 'in';
            }

            // Check if it's a relationship filter or external table reference
            if (Str::contains($column, '.')) {
                // Determine if it's a relationship or external table reference
                if ($this->isRelationship($query->getModel(), $column)) {
                    $this->applyRelationshipFilter($query, $column, $operator, $value);
                } else {
                    // Treat as external table.column or database.table.column reference
                    $this->applyExternalTableFilter($query, $column, $operator, $value);
                }
            } else {
                $this->applyFilter($query, $column, $operator, $value);
            }
        }
    }

    // =========================================================================
    // FILTER FIELDS, SEARCH AND "BELOW"
    // =========================================================================

    public const FILTER_FIELD_TYPES = ['text', 'number', 'date', 'boolean', 'select', 'select_paginated'];

    /**
     * The module's declared filter fields in the response shape
     * {key, label, type, options?: [{value,label}], module?, below?, operators?}, or null when the
     * list service declares none (its response is then unchanged). A list service declares them in
     * `public function filterFields(): array`; it must include a `search` field of type text.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function declaredFilterFields(): ?array
    {
        if (! method_exists(static::class, 'filterFields')) {
            return null;
        }

        $fields = [];
        foreach ($this->filterFields() as $field) {
            $type = $field['type'] ?? 'text';
            if (! in_array($type, self::FILTER_FIELD_TYPES, true) || empty($field['key'])) {
                throw new \LogicException(static::class.': filter field "'.($field['key'] ?? '?').'" needs a key and one of the types '.implode('|', self::FILTER_FIELD_TYPES).'.');
            }
            if ($type === 'select_paginated' && empty($field['module'])) {
                throw new \LogicException(static::class.': select_paginated filter field "'.$field['key'].'" needs a module.');
            }

            $fields[] = array_filter([
                'key' => $field['key'],
                'label' => $field['label'] ?? Str::headline($field['key']),
                'type' => $type,
                'options' => isset($field['options']) ? $this->filterOptions($field['options']) : null,
                'module' => $field['module'] ?? null,
                'below' => ! empty($field['below']) ? true : null,
                'operators' => $field['operators'] ?? null,
            ], fn ($value) => $value !== null);
        }

        $search = collect($fields)->firstWhere('key', 'search');
        if (! $search || $search['type'] !== 'text') {
            throw new \LogicException(static::class.' must declare a filter field "search" of type text.');
        }

        return $fields;
    }

    /** @return array<int, array{value: string, label: string}> */
    private function filterOptions(iterable $options): array
    {
        return collect($options)->map(function ($option) {
            $option = is_object($option) ? (array) (method_exists($option, 'toArray') ? $option->toArray() : $option) : (array) $option;

            return ['value' => (string) ($option['value'] ?? $option['id']), 'label' => (string) ($option['label'] ?? $option['name'])];
        })->values()->all();
    }

    /** Keys of the declared location filter fields (select_paginated over the Locations module). */
    private function locationFilterKeys(): array
    {
        return collect($this->declaredFilterFields() ?? [])->where('module', 'Locations')->pluck('key')->all();
    }

    /**
     * The given location ids and every descendant of them.
     *
     * @return int[]
     */
    private function withDescendantLocations($value): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) $value)));

        return DB::table('location_closures')->whereIn('ancestor_id', $ids)->pluck('descendant_id')
            ->merge($ids)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** `filters[search]`: OR a LIKE over $searchableFields; an empty term filters nothing. */
    protected function applySearchFilter(Builder $query, $term): void
    {
        $term = trim((string) (is_array($term) ? ($term[0] ?? '') : $term));
        $columns = $this->getStaticProperty('searchableFields', []);
        if ($term === '' || empty($columns)) {
            return;
        }

        $like = '%'.$term.'%';

        $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                if (Str::contains($column, '.')) {
                    [$relation, $relationColumn] = explode('.', $column, 2);
                    $q->orWhereHas($relation, fn (Builder $r) => $r->where($relationColumn, 'like', $like));
                } else {
                    $q->orWhere($q->getModel()->qualifyColumn($column), 'like', $like);
                }
            }
        });
    }

    /**
     * Apply sorting to the query, supporting normal fields, relationships values
     *
     * @param  Builder  $query  The query builder instance
     * @param  string  $sortField  Field to sort by
     * @param  string  $direction  Sort direction (asc/desc)
     */
    protected function applySorting(Builder $query, string $sortField, string $direction = 'asc'): void
    {
        // Check if it's a relationship sort or external table reference
        if (Str::contains($sortField, '.')) {
            // Determine if it's a relationship or external table reference
            if ($this->isRelationship($query->getModel(), $sortField)) {
                $this->applyRelationshipSorting($query, $sortField, $direction);
            } else {
                // Treat as external table.column or database.table.column reference
                $query->orderBy($sortField, $direction);
            }
        } else {
            $query->orderBy($sortField, $direction);
        }

        // A tie-breaker, always.
        //
        // The default sort is `created_at desc`, and a seeder writes hundreds of rows inside the
        // same second. Ties in the sort column leave LIMIT/OFFSET free to order the tied rows
        // differently for each page, so a client paging through the collection receives one row
        // twice and never sees another — with a `total` that still adds up, which is why it does
        // not look like a failure. Measured on /api/permissions/list: 220 rows fetched over three
        // pages, 219 distinct, and the row that never arrived was a permission no role could then
        // be granted, because it was not on the screen to tick.
        //
        // Ordering by the primary key last makes the sort a total order and costs nothing when
        // the leading column already separates the rows.
        $key = $query->getModel()->getQualifiedKeyName();
        if ($sortField !== $key && $sortField !== $query->getModel()->getKeyName()) {
            $query->orderBy($key, $direction);
        }
    }

    /**
     * Apply a filter on a relationship column
     *
     * @param  Builder  $query  The query builder instance
     * @param  string  $column  The relationship column (e.g., 'user.name')
     * @param  string  $operator  The operator to use
     * @param  mixed  $value  The value to filter by
     */
    protected function applyRelationshipFilter(Builder $query, string $column, string $operator, $value): void
    {
        $parts = explode('.', $column);
        $relationship = $parts[0];
        $relationshipColumn = $parts[1];

        $query->whereHas($relationship, function ($q) use ($relationshipColumn, $operator, $value) {
            $this->applyFilter($q, $relationshipColumn, $operator, $value);
        });
    }

    /**
     * Apply sorting on a relationship column
     *
     * @param  Builder  $query  The query builder instance
     * @param  string  $column  The relationship column (e.g., 'user.name')
     * @param  string  $direction  Sort direction (asc/desc)
     */
    protected function applyRelationshipSorting(Builder $query, string $column, string $direction = 'asc'): void
    {
        $parts = explode('.', $column);
        $relationship = $parts[0];
        $relationshipColumn = $parts[1];

        // Get the relation instance
        $relationInstance = $this->getRelationInstance($query->getModel(), $relationship);
        if (! $relationInstance) {
            // Fallback to regular sorting if relation not found
            $query->orderBy($query->getModel()->getTable().'.'.$parts[0], $direction);

            return;
        }

        // Handle the relationship based on its type
        if ($relationInstance instanceof BelongsTo) {
            $this->applyBelongsToRelationshipSorting($query, $relationInstance, $relationshipColumn, $direction);
        } else {
            // Default handling for other relationship types
            $this->applyDefaultRelationshipSorting($query, $relationInstance, $relationshipColumn, $direction);
        }
    }

    /**
     * Apply sorting for a BelongsTo relationship
     *
     * @param  Builder  $query  The query builder instance
     * @param  BelongsTo  $relation  The relationship instance
     * @param  string  $column  The column on the related table to sort by
     * @param  string  $direction  Sort direction
     */
    protected function applyBelongsToRelationshipSorting(Builder $query, BelongsTo $relation, string $column, string $direction): void
    {
        $relatedTable = $relation->getRelated()->getTable();
        $parentTable = $query->getModel()->getTable();

        // For self-referencing tables, use an alias to avoid collisions
        $tableAlias = $parentTable === $relatedTable
            ? $relatedTable.'_'.Str::snake($relation->getRelationName())
            : $relatedTable;

        // Get foreign and owner keys
        $foreignKey = $relation->getForeignKeyName(); // This gets the actual foreign key name
        $ownerKey = $relation->getOwnerKeyName(); // This gets the primary/referenced key name

        // For self-referencing tables, we must use aliased column references
        $joinCondition = $parentTable.'.'.$foreignKey;
        $referencedColumn = $parentTable === $relatedTable
            ? $tableAlias.'.'.$ownerKey
            : $relatedTable.'.'.$ownerKey;

        // Create join with proper alias if needed
        if ($parentTable === $relatedTable) {
            $query->leftJoin("$relatedTable as $tableAlias", $joinCondition, '=', $referencedColumn);
            $query->orderBy("$tableAlias.$column", $direction);
        } else {
            $query->leftJoin($relatedTable, $joinCondition, '=', $referencedColumn);
            $query->orderBy("$relatedTable.$column", $direction);
        }

        // Ensure we only select from parent table to avoid duplicate columns
        $query->select("$parentTable.*");
    }

    /**
     * Apply default sorting for other relationship types
     *
     * @param  Builder  $query  The query builder instance
     * @param  Relation  $relation  The relationship instance
     * @param  string  $column  The column on the related table to sort by
     * @param  string  $direction  Sort direction
     */
    protected function applyDefaultRelationshipSorting(Builder $query, Relation $relation, string $column, string $direction): void
    {
        $relatedTable = $relation->getRelated()->getTable();
        $parentTable = $query->getModel()->getTable();

        // Attempt to determine the relationship's foreign key
        // This is a simplified approach that may need customizing for complex relationships
        $foreignKey = Str::snake($relation->getRelationName()).'_id';

        if (method_exists($relation, 'getForeignKeyName')) {
            $foreignKey = $relation->getForeignKeyName();
        }

        // Get the local key
        $localKey = 'id';
        if (method_exists($relation, 'getLocalKeyName')) {
            $localKey = $relation->getLocalKeyName();
        }

        // Apply join and sorting
        $query->leftJoin($relatedTable, "$parentTable.$foreignKey", '=', "$relatedTable.$localKey")
            ->orderBy("$relatedTable.$column", $direction)
            ->select("$parentTable.*");
    }

    /**
     * Check if a dot-notation column is a relationship or external table reference
     *
     * @param  mixed  $model  The model instance
     * @param  string  $column  The column with dot notation (e.g., 'user.name' or 'external_table.column')
     * @return bool True if it's a relationship, false if it's an external table reference
     */
    protected function isRelationship($model, string $column): bool
    {
        $parts = explode('.', $column);

        // If more than 2 parts, it's likely an external database reference (e.g., 'db.table.column')
        // or a nested relationship (e.g., 'user.profile.name')
        if (count($parts) > 2) {
            // Check if first part is a relationship that might have nested relationships
            $firstPart = $parts[0];
            if (method_exists($model, $firstPart)) {
                try {
                    $relation = $model->{$firstPart}();
                    if ($relation instanceof Relation) {
                        // Check if the related model has the next part as a relationship
                        $relatedModel = $relation->getRelated();
                        if (count($parts) === 3 && method_exists($relatedModel, $parts[1])) {
                            return true; // Nested relationship
                        }
                    }
                } catch (\Exception $e) {
                    // Not a relationship
                }
            }

            // More than 2 parts and not a nested relationship = external table reference
            return false;
        }

        // For 2 parts, check if first part is a relationship method
        $relationshipName = $parts[0];

        // Check if it's a relationship method on the model
        if (method_exists($model, $relationshipName)) {
            try {
                $relation = $model->{$relationshipName}();
                if ($relation instanceof Relation) {
                    return true; // It's a relationship
                }
            } catch (\Exception $e) {
                // Method exists but doesn't return a relation
            }
        }

        // Not a relationship - treat as external table.column reference
        return false;
    }

    /**
     * Get the relation instance from a model
     *
     * @param  mixed  $model  The model instance
     * @param  string  $relationshipName  The name of the relationship
     * @return Relation|null The relation instance or null if not found
     */
    protected function getRelationInstance($model, string $relationshipName): ?Relation
    {
        if (! method_exists($model, $relationshipName)) {
            return null;
        }

        try {
            return $model->{$relationshipName}();
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Apply a filter on an external table column (not a relationship)
     * Supports formats like: 'table.column' or 'database.table.column'
     * Note: User is responsible for ensuring the table is joined
     *
     * @param  Builder  $query  The query builder instance
     * @param  string  $column  The external table column (e.g., 'external_table.name' or 'external_db.table.name')
     * @param  string  $operator  The operator to use
     * @param  mixed  $value  The value to filter by
     */
    protected function applyExternalTableFilter(Builder $query, string $column, string $operator, $value): void
    {
        $parts = explode('.', $column);

        // Handle different formats:
        // - 'table.column' (2 parts)
        // - 'database.table.column' (3 parts)
        if (count($parts) === 2) {
            // Format: 'table.column' - use as qualified column name
            $qualifiedColumn = $column;
            $this->applyFilterOnQualifiedColumn($query, $qualifiedColumn, $operator, $value);

        } elseif (count($parts) === 3) {
            // Format: 'database.table.column' - cross-database query
            $qualifiedColumn = $column;
            $this->applyFilterOnQualifiedColumn($query, $qualifiedColumn, $operator, $value);
        } else {
            // Invalid format - log or handle error
            Log::warning("Invalid external table column format: $column");
        }
    }

    /**
     * Apply a filter on a qualified column (table.column or database.table.column)
     *
     * @param  Builder  $query  The query builder instance
     * @param  string  $qualifiedColumn  The qualified column name (e.g., 'table.column')
     * @param  string  $operator  The operator to use
     * @param  mixed  $value  The value to filter by
     */
    protected function applyFilterOnQualifiedColumn(Builder $query, string $qualifiedColumn, string $operator, $value): void
    {
        $dbOperator = self::$operators[$operator] ?? '=';

        switch ($operator) {
            case 'contains':
                $query->where($qualifiedColumn, 'like', "%{$value}%");
                break;

            case 'begins':
                $query->where($qualifiedColumn, 'like', "{$value}%");
                break;

            case 'ends':
                $query->where($qualifiedColumn, 'like', "%{$value}");
                break;

            case 'in':
                $query->whereIn($qualifiedColumn, is_array($value) ? $value : [$value]);
                break;

            case 'nin':
                $query->whereNotIn($qualifiedColumn, is_array($value) ? $value : [$value]);
                break;

            case 'eq':
                if ($this->isBareDateValue($value)) {
                    $query->whereBetween($qualifiedColumn, [$this->startOfDay($value), $this->endOfDay($value)]);
                } else {
                    $query->where($qualifiedColumn, '=', $value);
                }
                break;

            case 'neq':
                if ($this->isBareDateValue($value)) {
                    $query->where(function (Builder $q) use ($qualifiedColumn, $value) {
                        $q->where($qualifiedColumn, '<', $this->startOfDay($value))
                            ->orWhere($qualifiedColumn, '>', $this->endOfDay($value));
                    });
                } else {
                    $query->where($qualifiedColumn, '!=', $value);
                }
                break;

            case 'gt':
                // after a day is after its last second, not after its midnight
                $query->where($qualifiedColumn, '>', $this->isBareDateValue($value) ? $this->endOfDay($value) : $value);
                break;

            case 'lte':
                $query->where($qualifiedColumn, '<=', $this->isBareDateValue($value) ? $this->endOfDay($value) : $value);
                break;

            case 'between':
                if (is_array($value) && count($value) === 2) {
                    $query->whereBetween($qualifiedColumn, [
                        $this->isBareDateValue($value[0]) ? $this->startOfDay($value[0]) : $value[0],
                        $this->isBareDateValue($value[1]) ? $this->endOfDay($value[1]) : $value[1],
                    ]);
                }
                break;

            case 'null':
                $query->whereNull($qualifiedColumn);
                break;

            case 'not_null':
                $query->whereNotNull($qualifiedColumn);
                break;

            default:
                $query->where($qualifiedColumn, $dbOperator, $value);
                break;
        }
    }

    /**
     * Apply sorting on an external table column (not a relationship)
     * Supports formats like: 'table.column' or 'database.table.column'
     * Note: User is responsible for ensuring the table is joined
     *
     * @param  Builder  $query  The query builder instance
     * @param  string  $column  The external table column (e.g., 'external_table.name')
     * @param  string  $direction  Sort direction (asc/desc)
     */
    protected function applyExternalTableSorting(Builder $query, string $column, string $direction = 'asc'): void
    {
        $parts = explode('.', $column);

        // Handle different formats:
        // - 'table.column' (2 parts)
        // - 'database.table.column' (3 parts)
        if (count($parts) === 2 || count($parts) === 3) {
            // Use the column as-is (user ensures table is joined)

        } else {
            // Invalid format - log or handle error
            Log::warning("Invalid external table column format for sorting: $column");
        }
    }

    /**
     * Get the operator value for direct where clauses
     *
     * @param  string  $operator  The operator name
     * @param  mixed  $value  The value
     * @return string The SQL operator
     */
    protected function getOperatorValue(string $operator, $value): string
    {
        return self::$operators[$operator] ?? '=';
    }

    /**
     * Safely get a static property from the class using this trait
     *
     * @param  string  $propertyName  The property name
     * @param  mixed  $default  Default value if property doesn't exist
     * @return mixed The property value or default
     */
    protected function getStaticProperty(string $propertyName, $default = null)
    {
        if (property_exists(static::class, $propertyName)) {
            try {
                $reflection = new \ReflectionClass(static::class);
                $property = $reflection->getStaticPropertyValue($propertyName, $default);

                return $property ?? $default;
            } catch (\ReflectionException $e) {
                return $default;
            }
        }

        return $default;
    }

    /**
     * Apply a single filter based on the operator
     *
     * @param  Builder  $query  The query builder instance
     * @param  string  $column  The column to filter on
     * @param  string  $operator  The operator to use
     * @param  mixed  $value  The value to filter by
     */
    protected function applyFilter(Builder $query, string $column, string $operator, $value): void
    {
        $dbOperator = self::$operators[$operator];

        switch ($operator) {
            case 'contains':
                $query->where($column, 'like', "%{$value}%");
                break;

            case 'begins':
                $query->where($column, 'like', "{$value}%");
                break;

            case 'ends':
                $query->where($column, 'like', "%{$value}");
                break;

            case 'in':
                $query->whereIn($column, is_array($value) ? $value : [$value]);
                break;

            case 'nin':
                $query->whereNotIn($column, is_array($value) ? $value : [$value]);
                break;

            case 'eq':
                if ($this->isBareDateValue($value)) {
                    $query->whereBetween($column, [$this->startOfDay($value), $this->endOfDay($value)]);
                } else {
                    $query->where($column, '=', $value);
                }
                break;

            case 'neq':
                if ($this->isBareDateValue($value)) {
                    $query->where(function (Builder $q) use ($column, $value) {
                        $q->where($column, '<', $this->startOfDay($value))
                            ->orWhere($column, '>', $this->endOfDay($value));
                    });
                } else {
                    $query->where($column, '!=', $value);
                }
                break;

            case 'gt':
                // after a day is after its last second, not after its midnight
                $query->where($column, '>', $this->isBareDateValue($value) ? $this->endOfDay($value) : $value);
                break;

            case 'lte':
                $query->where($column, '<=', $this->isBareDateValue($value) ? $this->endOfDay($value) : $value);
                break;

            case 'between':
                if (is_array($value) && count($value) === 2) {
                    $query->whereBetween($column, [
                        $this->isBareDateValue($value[0]) ? $this->startOfDay($value[0]) : $value[0],
                        $this->isBareDateValue($value[1]) ? $this->endOfDay($value[1]) : $value[1],
                    ]);
                }
                break;

            case 'null':
                $query->whereNull($column);
                break;

            case 'not_null':
                $query->whereNotNull($column);
                break;

            default:
                $query->where($column, $dbOperator, $value);
                break;
        }
    }

    /**
     * True when $value looks like a bare "YYYY-MM-DD" date with no time
     * component — exactly what a native `<input type="date">` filter widget
     * sends, even when the underlying column is a datetime/timestamp (e.g.
     * "created_at", or any other date/datetime column rendered via
     * DataTableFilter.vue's 'date' filter type). An exact '=' comparison of
     * a bare date against a full timestamp column would otherwise (almost)
     * never match, since the stored value always carries a time-of-day —
     * callers expand a single date into a whole-day range instead.
     */
    protected function isBareDateValue($value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }

    protected function startOfDay(string $date): string
    {
        return "{$date} 00:00:00";
    }

    protected function endOfDay(string $date): string
    {
        return "{$date} 23:59:59";
    }

    /**
     * Export the query results to various formats
     *
     * @param  array  $data  Validated request data
     * @param  string  $modelClass  Model class to query
     * @param  string  $format  Export format (csv, xlsx, pdf)
     */
    protected function exportData(
        array $data,
        Builder $query,
        ?bool $paginate = true,
        ?string $format = 'csv',
        ?callable $enrich = null
    ): mixed {
        $originalData = $data;
        $result = $this->processListQuery($data, $query, $paginate);

        if ($result instanceof LengthAwarePaginator) {
            $data = $result->getCollection()->toArray();
        } elseif (is_array($result) && isset($result['data'])) {
            $data = $result['data'];
        } elseif ($result instanceof \Illuminate\Support\Collection) {
            $data = $result->toArray();
        } else {
            $data = $result;
        }

        // Enrich exactly once here -- processListQuery() above is called
        // without an enricher so the paginated/non-paginated branches never
        // double-enrich a row that also flows through this path.
        $data = $this->applyListEnricher($enrich, $data, $originalData);

        // Format exported data including relationships if needed
        $exportData = $this->formatExportData($data);

        // Implementation of export would depend on the library used
        // This is a placeholder for the export functionality
        return match ($format) {
            'csv' => $this->exportToCsv($exportData),
            'xlsx' => $this->exportToExcel($exportData),
            'pdf' => $this->exportToPdf($exportData),
            default => $exportData,
        };
    }

    /**
     * Format data for export, including relationship data
     *
     * @param  mixed  $results  The query results
     * @return array Formatted data for export
     */
    protected function formatExportData($results): array
    {
        // If a specific formatting method exists, use it
        if (method_exists(self::class, 'formatDataForExport')) {
            return $this->formatDataForExport($results);
        }

        return $results;
    }

    /**
     * Flattens any non-scalar column value (eager-loaded relation arrays,
     * nested objects/enums cast to arrays, etc.) to a CSV-safe string.
     * fputcsv() only accepts scalars per field -- an unflattened row
     * throws "Array to string conversion" the moment any exported column
     * (e.g. a relation like `status`) isn't already scalar. Confirmed live
     * against Users' export (status relation): 500 without this.
     */
    protected function flattenExportRow(array $row): array
    {
        return array_map(function ($value) {
            if (is_array($value)) {
                return json_encode($value);
            }
            if (is_object($value)) {
                return method_exists($value, '__toString') ? (string) $value : json_encode($value);
            }

            return $value;
        }, $row);
    }

    protected function exportToCsv($data): StreamedResponse
    {
        $filename = 'export_'.date('Ymd_His').'.csv';

        return response()->stream(function () use ($data) {
            $handle = fopen('php://output', 'w');
            if (! empty($data)) {
                $firstRow = (array) ($data[0] ?? []);
                if (! empty($firstRow)) {
                    fputcsv($handle, array_keys($firstRow));
                }
                foreach ($data as $row) {
                    fputcsv($handle, $this->flattenExportRow((array) $row));
                }
            }
            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    protected function exportToExcel($data): StreamedResponse
    {
        $filename = 'export_'.date('Ymd_His').'.xlsx';

        return response()->stream(function () use ($data) {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            if (! empty($data)) {
                $headers = array_keys((array) ($data[0] ?? []));
                foreach ($headers as $col => $header) {
                    $sheet->setCellValue([$col + 1, 1], $header);
                }
                foreach ($data as $rowIdx => $record) {
                    foreach (array_values((array) $record) as $col => $value) {
                        $sheet->setCellValue(
                            [$col + 1, $rowIdx + 2],
                            is_array($value) || is_object($value) ? json_encode($value) : $value
                        );
                    }
                }
                foreach (range(1, count($headers)) as $colIdx) {
                    $sheet->getColumnDimensionByColumn($colIdx)->setAutoSize(true);
                }
            }
            (new XlsxWriter($spreadsheet))->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    protected function exportToPdf($data): mixed
    {
        $filename = 'export_'.date('Ymd_His').'.pdf';
        $html = '<html><head><style>
            body{font-family:Arial,sans-serif;font-size:11px}
            table{width:100%;border-collapse:collapse}
            th,td{border:1px solid #ddd;padding:5px 7px;text-align:left}
            th{background:#f2f2f2;font-weight:bold}
            tr:nth-child(even){background:#f9f9f9}
        </style></head><body>';

        if (! empty($data)) {
            $html .= '<table><thead><tr>';
            foreach (array_keys((array) ($data[0] ?? [])) as $header) {
                $html .= '<th>'.htmlspecialchars((string) $header).'</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($data as $record) {
                $html .= '<tr>';
                foreach ((array) $record as $value) {
                    $v = is_array($value) || is_object($value) ? json_encode($value) : (string) $value;
                    $html .= '<td>'.htmlspecialchars($v).'</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p>No data to export.</p>';
        }
        $html .= '</body></html>';

        return Pdf::loadHTML($html)->setPaper('a4', 'landscape')->download($filename);
    }

    /**
     * Apply location filtering to the query
     * Delegates to LocationContextService which handles all location-specific logic
     *
     * @param  array  $data  Request data containing location filter parameters
     */
    protected function applyLocationFiltering(Builder $query, array $data): void
    {
        // A *ListService may declare `protected static bool $locationScopeDisabled = true;` --
        // emitted by the engine for a module that says `"location_bearing": false` while having a
        // location_id column. The column then records where a row happened and does not restrict
        // who may see it; without this the filter below keys on the column alone and scopes the
        // list while the model's own flag (which the by-uuid record scope reads) says it is not.
        // Opt-in per service: a model that simply never declared anything stays scoped.
        if ((bool) $this->getStaticProperty('locationScopeDisabled', false)) {
            return;
        }

        $user = Auth::user();
        if (! $user) {
            return;
        }

        // Per-caller opt-in: a *ListService may declare
        // `protected static bool $locationScopeIncludesNull = true;` to have a
        // NULL location_id treated as visible to everyone under this filter,
        // rather than silently excluded (SQL's IN never matches NULL). Defaults
        // to false — a no-op for every module that doesn't declare it.
        $includeNullLocation = (bool) $this->getStaticProperty('locationScopeIncludesNull', false);

        app(LocationContextService::class)->applyLocationFiltering(
            $query,
            $user,
            $data,
            $includeNullLocation
        );
    }
}
