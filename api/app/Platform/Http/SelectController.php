<?php

namespace App\Platform\Http;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleResolver;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SelectController
{
    use SelectTrait;

    /**
     * Modules are resolved dynamically from the registry via ModuleResolver.
     * No hardcoded whitelist needed — if a module is registered, it's accessible.
     *
     * ALIASES allow custom select endpoints that map to a different module
     * and/or use a custom format method.
     *
     * Format: 'AliasName' => ['module' => 'ActualModule', 'format' => 'formatMethodName']
     *
     * Examples:
     *   '/select/ActiveProjects'         → Projects model + formatActiveProjects()
     *   '/select/ActiveNotificationActions' → NotificationActions + formatActiveNotificationActions()
     *
     * If only 'module' is set, the alias resolves to that module's model with default query.
     * If 'format' is set, that method (from SelectTrait) is used instead of default query.
     * If neither is set, the alias name itself is used as the module name.
     */
    protected const ALIASES = [
        // Example: 'ActiveProjects' => ['module' => 'Projects', 'format' => 'formatActiveProjects'],
    ];

    /**
     * Pickers answered by their own handler (same envelope, own permission), e.g. 'OpenTasks' => [OpenTasksSelect::class,
     * 'Tasks.create']. The permission may be a list: any one of them.
     *
     * @var array<string, array{0: class-string, 1: string|string[]}>
     */
    public const HANDLERS = [];

    /** True while handle() builds the picker's own page (not the ids[] lookups, not the global search). */
    public static bool $picking = false;

    /**
     * Generic select endpoint for any module
     * Route: /select/{module}
     *
     * SECURITY FEATURES:
     * - Requires auth:sanctum middleware (no unauthenticated access)
     * - Checks user has {Module}.list, or may create or edit records of a module that picks this one (PickerAccess)
     * - Validates module is in whitelist
     * - Validates and sanitizes search input
     * - Rate limited to 60 requests per minute
     * - Audit logs sensitive module accesses
     *
     * Supports:
     * - Pagination: ?page=1&per_page=20
     * - Search: ?search=term (2-255 characters)
     * - Include IDs: ?id[]=1&id[]=2 (ensures these items are in results)
     * - Exclude IDs: ?exclude[]=1&exclude[]=2 (never surfaced, at the query
     *   level — applied BEFORE pagination, so total/last_page/has-more stay
     *   accurate. A picker that filtered excluded options out of the
     *   response client-side instead would report a page's true size as
     *   smaller than what pagination metadata claims, and — for a page
     *   consisting entirely of excluded items — could render as an empty,
     *   seemingly-broken page despite valid results existing on the next
     *   one. E.g. a self-referential "parent" picker excluding a record's
     *   own descendants to prevent circular references.)
     */
    public function handle(Request $request, string $module)
    {
        try {
            // 1. RESOLVE MODULE — check aliases first, then registry
            $requestedName = Str::studly(str_replace('-', '_', $module));
            if (isset(self::HANDLERS[$requestedName])) {
                [$handler, $permission] = self::HANDLERS[$requestedName];
                if (! collect((array) $permission)->contains(fn ($p) => Gate::allows('permission', [$p]))) {
                    return Helpers::error("Unauthorized to access {$requestedName}", 403);
                }

                return $handler::handle($request);
            }
            $alias = self::ALIASES[$requestedName] ?? null;

            // Resolve the actual module name (alias target or the requested name itself)
            $moduleName = $alias['module'] ?? $requestedName;
            $formatOverride = $alias['format'] ?? null;

            $modelClass = ModuleResolver::resolve($moduleName);

            if (! $modelClass) {
                Log::warning('Select module access denied — not in registry', [
                    'user_id' => auth()->id(),
                    'module' => $moduleName,
                    'requested' => $requestedName,
                    'ip' => $request->ip(),
                ]);

                return Helpers::error("Module '{$requestedName}' not available for selection", 403);
            }

            // 2. CHECK PERMISSION (against the actual module, not the alias)
            $lists = PickerAccess::lists($moduleName);
            if (! $lists && ! PickerAccess::picks($moduleName)) {
                Log::warning('Permission denied for select module', [
                    'user_id' => auth()->id(),
                    'module' => $moduleName,
                    'permission' => implode('|', PickerAccess::permissions($moduleName)),
                    'ip' => $request->ip(),
                ]);

                return Helpers::error("Unauthorized to access {$moduleName}", 403);
            }

            // 3. VALIDATE AND SANITIZE INPUT
            $search = trim((string) $request->input('search', ''));
            $filter = $request->input('filter', []);

            if (strlen($search) > 255) {
                return Helpers::error('Search query too long (max 255 characters)', 400);
            }
            if (strlen($search) > 0 && strlen($search) < 2) {
                return Helpers::error('Search query too short (min 2 characters)', 400);
            }

            if (! is_array($filter)) {
                return Helpers::error('filter must be a map of column => value(s)', 400);
            }

            // A refused key is an error, not a silently-ignored one: ignoring
            // it would just return every row, which reads to the caller as
            // "this filter matched everything" instead of "this filter isn't
            // allowed" -- and an unlisted column let any picker user
            // equality-probe a column such as a password hash that was
            // never meant to be client-filterable at all.
            $allowedFilters = self::selectFilterableFields($modelClass, $moduleName);
            foreach (array_keys($filter) as $field) {
                if (! in_array($field, $allowedFilters, true)) {
                    Log::warning('Select filter refused — column not filterable', [
                        'user_id' => auth()->id(),
                        'module' => $moduleName,
                        'field' => $field,
                        'ip' => $request->ip(),
                    ]);

                    return Helpers::error("Filtering {$moduleName} by '{$field}' is not allowed", 400);
                }
            }

            $page = max(1, (int) $request->input('page', 1));
            $perPage = min(max(1, (int) $request->input('per_page', 20)), 100);

            $ids = array_filter((array) $request->input('id', []), function ($id) {
                return is_numeric($id) && (int) $id > 0;
            });
            $ids = array_slice($ids, 0, 50);

            // `ids[]` are the current choices of a picker (uuid or numeric id); they come back in
            // `selected` with a flag when archived, deleted or out of the caller's reach.
            $requestedIds = array_slice(array_values(array_unique(array_filter(
                (array) $request->input('ids', []),
                fn ($id) => (is_string($id) || is_int($id)) && (string) $id !== ''
            ), SORT_REGULAR)), 0, 50);

            // `after` (even empty) switches to opaque keyset paging on id; `page` stays the default.
            $cursorMode = $request->has('after');
            $afterId = 0;
            if ($cursorMode) {
                $afterId = self::decodeCursor((string) $request->input('after', ''));
                if ($afterId === null) {
                    return Helpers::error('after is not a valid cursor', 400);
                }
            }

            $excludeIds = array_filter((array) $request->input('exclude', []), function ($id) {
                return is_numeric($id) && (int) $id > 0;
            });
            $excludeIds = array_slice($excludeIds, 0, 500);
            // Pickers whose value is the uuid exclude by uuid.
            $excludeUuids = array_slice(array_values(array_filter((array) $request->input('exclude', []), fn ($id) => is_string($id) && Str::isUuid($id))), 0, 500);

            // 6. GET QUERY (with custom formatting if available), scoped to the user's locations
            // Priority: alias format override > format{RequestedName} > format{ModuleName} > default
            $formatMethodName = self::resolveFormatMethod($requestedName, $moduleName, $formatOverride);
            // Someone who only picks these records reads them by the module's own label; the request names one when there is none.
            $label = $request->input('label');
            if (! $lists && self::resolveLabelColumn(null, $modelClass, (new $modelClass)->getTable()) !== null) {
                $label = null;
            }
            self::$picking = true;
            try {
                $query = self::searchQuery($modelClass, $moduleName, $formatMethodName, $search, $label);
            } finally {
                self::$picking = false;
            }

            // Applied unconditionally after either branch above builds $query
            // (both return a plain Builder either way) -- this used to live
            // only inside the default-query branch, so any module with a
            // custom format{Module}() override silently ignored ?filter[]
            // entirely: no error, the picker just returned every row.
            if (! empty($filter)) {
                foreach ($filter as $field => $value) {
                    // An array value (filter[x][]=1) threw a TypeError out
                    // of explode() here, uncaught by this method's own
                    // catch (\Exception) -- a real 500, not the 400 a bad
                    // request should get.
                    $query->whereIn($field, is_array($value) ? array_values($value) : explode(',', (string) $value));
                }
            }

            if (! empty($excludeIds)) {
                $query->whereNotIn('id', $excludeIds);
            }
            if ($excludeUuids !== [] && Schema::hasColumn((new $modelClass)->getTable(), 'uuid')) {
                $query->whereNotIn($query->getModel()->getTable().'.uuid', $excludeUuids);
            }

            // 7. GET ITEMS TO INCLUDE (by ID) - these should always be in results
            // NOTE: We use a fresh query instead of clone to avoid shared reference issues
            // PHP's clone does a shallow copy, which can corrupt the main query's where clauses
            $includeItems = [];
            if (! empty($ids)) {
                if ($formatMethodName !== null) {
                    $includeQuery = self::formatQuery($formatMethodName, '');
                } else {
                    $includeQuery = $modelClass::query();
                }
                $includeQuery = self::scopeToAccessibleLocations($includeQuery, $modelClass);
                $includeItems = $includeQuery->whereIn('id', $ids)->get()->toArray();
            }

            $labelColumn = $formatMethodName !== null ? 'name' : self::resolveLabelColumn($label, $modelClass, (new $modelClass)->getTable());

            // 8. GET RESULTS: a page, or a keyset window after the cursor
            if ($cursorMode) {
                $table = $query->getModel()->getTable();
                $rows = $query->reorder()->orderBy("{$table}.id")->where("{$table}.id", '>', $afterId)->limit($perPage + 1)->get();
                $hasMore = $rows->count() > $perPage;
                $paginatedItems = $rows->take($perPage)->toArray();
                $nextCursor = $hasMore ? self::encodeCursor((int) end($paginatedItems)['id']) : null;
                $meta = ['per_page' => $perPage, 'has_more' => $hasMore, 'next_cursor' => $nextCursor];
            } else {
                $paginator = $query->paginate($perPage, ['*'], 'page', $page);
                $paginatedItems = $paginator->getCollection()->toArray();
                $meta = [
                    'current_page' => $paginator->currentPage(),
                    'from' => $paginator->firstItem(),
                    'last_page' => $paginator->lastPage(),
                    'path' => $paginator->path(),
                    'per_page' => $paginator->perPage(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                    'has_more' => $paginator->hasMorePages(),
                    'next_cursor' => null,
                ];
            }

            // 9. MERGE INCLUDE ITEMS WITH PAGINATED RESULTS
            // Remove duplicates (items that are already in paginated results)
            $paginatedIds = array_column($paginatedItems, 'id');
            $uniqueIncludeItems = array_filter($includeItems, function ($item) use ($paginatedIds) {
                return ! in_array($item['id'], $paginatedIds);
            });

            // Combine: include items first, then paginated items
            $allItems = array_merge($uniqueIncludeItems, $paginatedItems);

            // Without the list permission a row is only what the picker shows, never the record's other columns. A module's
            // own query (its ModuleSelect) already says which columns those are.
            $shown = fn (array $item): array => $lists || $formatMethodName !== null ? $item : PickerAccess::shown($item);

            return Helpers::success([
                'data' => array_map(fn ($item) => $shown(self::decorate($item, $labelColumn)), $allItems),
                'selected' => array_map($shown, self::selectedItems($requestedIds, $modelClass, $formatMethodName, $labelColumn)),
                'meta' => $meta + [
                    'included_ids' => $ids,
                    'included_count' => count($uniqueIncludeItems),
                    'excluded_count' => count($excludeIds) + count($excludeUuids),
                ],
            ], 'Data fetched successfully');

        } catch (ApplicationException $e) {
            // The request asked for a picker that can't be drawn (no label it may show): a mistake in the caller, not a crash.
            Log::warning('Select request refused', ['user_id' => auth()->id(), 'module' => $module, 'error' => $e->getMessage()]);

            return Helpers::error($e->getMessage(), 400);
        } catch (\Exception $e) {
            Log::error('Select controller error', [
                'user_id' => auth()->id(),
                'module' => $module ?? 'unknown',
                'error' => $e->getMessage(),
            ]);

            return Helpers::error('Error fetching select data: '.$e->getMessage(), 500);
        }
    }

    /** An opaque cursor for keyset paging on id. */
    public static function encodeCursor(int $id): string
    {
        return rtrim(strtr(base64_encode(json_encode(['id' => $id])), '+/', '-_'), '=');
    }

    /** The id inside a cursor (0 for the empty cursor = from the start), or null when it is not one of ours. */
    public static function decodeCursor(string $cursor): ?int
    {
        if ($cursor === '') {
            return 0;
        }

        $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        return is_array($decoded) && isset($decoded['id']) && is_int($decoded['id']) && $decoded['id'] >= 0 ? $decoded['id'] : null;
    }

    /**
     * An option as the pickers read it: the row plus `label` (what to show) and `sub` (a second
     * line, when the row has an obvious one). `id` stays the row's own key; `uuid` rides along.
     */
    protected static function decorate(array $item, ?string $labelColumn): array
    {
        $label = (string) ($item[$labelColumn ?? 'name'] ?? $item['name'] ?? $item['id'] ?? '');
        $item['label'] = $label;

        // A module may shape its own options (present{Module} in SelectTrait), e.g. a label computed in PHP.
        $present = isset($item['_present']) ? (string) $item['_present'] : null;
        unset($item['_present']);
        if ($present !== null && method_exists(self::class, $present)) {
            return self::$present($item);
        }

        foreach (['code', 'email', 'username', 'mime_type'] as $column) {
            // A query that already says its second line (`as sub`, e.g. a ModuleSelect) keeps it.
            if (isset($item['sub']) && $item['sub'] !== '') {
                break;
            }
            if (! empty($item[$column]) && is_scalar($item[$column]) && (string) $item[$column] !== $label) {
                $item['sub'] = (string) $item[$column];
                break;
            }
        }

        return $item;
    }

    /**
     * The `{ id, uuid, label, sub }` of some records of a module, keyed by id, exactly as its picker shows them (its
     * format{Module}(), its ModuleSelect, its SELECT_LABEL or `name`): what a view service returns for a foreign key, so
     * a RecordLink names the record the way the picker does. Rows outside the caller's reach keep their label and
     * carry `restricted`, archived and deleted ones `archived` / `deleted`; another organization's never resolve.
     *
     * @param  array<int, int|string>  $ids  numeric ids and/or uuids
     * @return array<int, array<string, mixed>>
     */
    public static function labels(string $module, array $ids): array
    {
        $moduleName = Str::studly(str_replace('-', '_', $module));
        $modelClass = ModuleResolver::resolve($moduleName);
        if (! $modelClass || $ids === []) {
            return [];
        }
        $format = self::resolveFormatMethod($moduleName, $moduleName);
        $labelColumn = $format !== null ? 'name' : self::resolveLabelColumn(null, $modelClass, (new $modelClass)->getTable());
        $out = [];
        foreach (self::selectedItems(array_values(array_unique($ids, SORT_REGULAR)), $modelClass, $format, $labelColumn) as $item) {
            $out[(int) $item['id']] = $item;
        }

        return $out;
    }

    /**
     * resolve the labels of the current choices of a picker, in request order, even for rows
     * that are archived, deleted (soft) or outside the caller's locations. Such rows keep their
     * label and carry `archived`, `deleted` or `restricted` = true instead of vanishing. Rows of
     * another organization never resolve. A value that matches nothing is simply absent.
     *
     * @param  array<int, string|int>  $requested  uuids and/or numeric ids
     * @return array<int, array<string, mixed>>
     */
    protected static function selectedItems(array $requested, string $modelClass, ?string $formatMethodName, ?string $labelColumn): array
    {
        if ($requested === []) {
            return [];
        }

        $model = new $modelClass;
        $table = $model->getTable();
        $uuids = array_values(array_filter($requested, fn ($v) => is_string($v) && Str::isUuid($v)));
        $numeric = array_values(array_map('intval', array_filter($requested, fn ($v) => is_numeric($v) && (int) $v > 0)));
        $hasUuid = Schema::hasColumn($table, 'uuid');
        if ($numeric === [] && ($uuids === [] || ! $hasUuid)) {
            return [];
        }

        $matching = function (Builder $query) use ($table, $numeric, $uuids, $hasUuid): Builder {
            return $query->where(function ($q) use ($table, $numeric, $uuids, $hasUuid) {
                if ($numeric !== []) {
                    $q->orWhereIn("{$table}.id", $numeric);
                }
                if ($uuids !== [] && $hasUuid) {
                    $q->orWhereIn("{$table}.uuid", $uuids);
                }
            });
        };
        $base = fn (): Builder => $formatMethodName !== null ? self::formatQuery($formatMethodName, '') : $modelClass::query();
        $withTrashed = fn (Builder $query): Builder => in_array(SoftDeletes::class, class_uses_recursive($modelClass), true) ? $query->withTrashed() : $query;

        // Everything the caller could name inside the organization (soft-deleted rows included) ...
        $known = $withTrashed($base());
        $organizationId = CurrentOrganization::instance()->id();
        if ($organizationId !== null && ! Schema::hasColumn($table, 'organization_id')) {
            if ($model instanceof UsersModel) {
                $known->whereIn("{$table}.id", UserLocationsModel::query()->withoutGlobalScopes()->select('user_id')->whereIn('location_id', Organizations::locationIdsIn($organizationId)));
            } elseif (Schema::hasColumn($table, 'location_id')) {
                $known->whereIn("{$table}.location_id", Organizations::locationIdsIn($organizationId));
            }
        }
        $rows = $matching($known)->get()->map->toArray()->all();

        // ... and the part of it inside the caller's reach.
        $reachable = $matching(self::scopeToAccessibleLocations($withTrashed($base()), $modelClass))->pluck("{$table}.id")->map(fn ($id) => (int) $id)->all();

        $byRequest = [];
        foreach ($rows as $row) {
            $item = self::decorate($row, $labelColumn);
            if (! empty($item['deleted_at'])) {
                $item['deleted'] = true;
            }
            if ((isset($item['status_id']) && (string) $item['status_id'] === StatusesModel::INACTIVE) || ! empty($item['archived_at']) || (array_key_exists('is_active', $item) && ! $item['is_active'])) {
                $item['archived'] = true;
            }
            if (! in_array((int) $item['id'], $reachable, true)) {
                $item['restricted'] = true;
            }
            $byRequest[(string) $item['id']] = $item;
            if (! empty($item['uuid'])) {
                $byRequest[(string) $item['uuid']] = $item;
            }
        }

        $selected = [];
        foreach ($requested as $value) {
            if (isset($byRequest[(string) $value])) {
                $selected[(string) $byRequest[(string) $value]['id']] = $byRequest[(string) $value];
            }
        }

        return array_values($selected);
    }

    /**
     * The format{Module}() override that builds a module's select query, if it has one:
     * alias format override, then format{RequestedName}, then format{ModuleName}.
     */
    public static function resolveFormatMethod(string $requestedName, string $moduleName, ?string $formatOverride = null): ?string
    {
        $formatMethodName = $formatOverride ?? ('format'.$requestedName);

        // Also check format by actual module name if alias requested name didn't match
        if (! method_exists(self::class, $formatMethodName)) {
            $formatMethodName = 'format'.$moduleName;
        }

        if (method_exists(self::class, $formatMethodName)) {
            return $formatMethodName;
        }

        // A module's own picker query (module.json "select", ModuleSelect).
        return ModuleSelects::classOf($moduleName) !== null ? self::MODULE_SELECT.$moduleName : null;
    }

    /** resolveFormatMethod() answers this prefix plus the module key for a module that declares its own ModuleSelect. */
    public const MODULE_SELECT = 'module:';

    /** The query of a format{Module}() method or of a module's own ModuleSelect (resolveFormatMethod()). */
    public static function formatQuery(string $format, string $search): Builder
    {
        if (str_starts_with($format, self::MODULE_SELECT)) {
            return ModuleSelects::for(substr($format, strlen(self::MODULE_SELECT)))->query($search);
        }

        return self::$format($search);
    }

    /**
     * The select search of one module: its format{Module}() query, or the default query matching
     * the label column, `name` and id; then scoped to the user's accessible locations. The one place
     * the picker (/select/{module}) and the global search (/search) build their query, so they
     * can never disagree on what a term matches.
     */
    public static function searchQuery(string $modelClass, string $moduleName, ?string $formatMethodName, string $search, mixed $label = null): Builder
    {
        if ($formatMethodName !== null) {
            $query = self::formatQuery($formatMethodName, $search);
        } else {
            // Default query behavior
            $query = $modelClass::query();

            // A model with no 'name' column silently produced blank
            // option labels here (the default query aliases nothing,
            // and the frontend's getOptionLabel() defaults to 'name'
            // too) -- rows loaded fine but showed nothing clickable
            // except a bare checkmark. So the label column must be
            // KNOWN: either 'name', or the column the picker itself says
            // it displays via ?label= (every generated FK picker passes
            // its own option-label, which the generator derives from the
            // related module's primary field -- an `order_no`, a `code`).
            // With neither, fail loudly at first use and point at the
            // real fix (a "select" in the module's module.json aliasing
            // the real identifying column(s) as 'name', as WardsSelect does).
            $table = (new $modelClass)->getTable();
            $labelColumn = self::resolveLabelColumn($label, $modelClass, $table);
            if ($labelColumn === null) {
                throw new ApplicationException(
                    "Select endpoint for '{$moduleName}' has no 'name' column on '{$table}' and no format{$moduleName}() override, ".
                    'and the request named no valid ?label= column. '.
                    "Pass the column the picker displays as ?label=, or declare a ModuleSelect in the module's module.json (\"select\") ".
                    "aliasing the real identifying column(s) as 'name' (see Wards/WardsSelect.php for the pattern) -- ".
                    'otherwise every option in this picker renders with a blank label.'
                );
            }

            // Apply search if provided - search the displayed label column, 'name' when it
            // also exists (what this always searched), and id.
            if (! empty($search)) {
                $searchColumns = array_values(array_unique(array_filter([
                    $labelColumn,
                    Schema::hasColumn($table, 'name') ? 'name' : null,
                ])));
                $query->where(function ($q) use ($search, $searchColumns) {
                    foreach ($searchColumns as $column) {
                        $q->orWhere($column, 'like', "%{$search}%");
                    }
                    $q->orWhere('id', 'like', "%{$search}%");
                });
            }
        }

        return self::scopeToAccessibleLocations($query, $modelClass);
    }

    /**
     * The column a default-query picker displays and searches: the one the picker
     * names via `?label=` when that is a real, non-hidden column of the target
     * table, else the model's own SELECT_LABEL, else `name`, else null (the caller fails loudly -- see handle()).
     *
     * The request value is untrusted, so it is held to a bare identifier AND checked
     * against the table's real columns before it can reach a query, and a column the
     * model hides (a password hash, a token) is refused the same way an unlisted
     * ?filter[] column is: it is never a valid label, whatever the picker asks for. So is a column the module's own list
     * neither shows, searches nor filters by: searching a label would answer what an undisclosed column holds.
     */
    public static function resolveLabelColumn(mixed $requested, string $modelClass, string $table): ?string
    {
        if (
            is_string($requested)
            && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $requested) === 1
            && ! in_array($requested, (new $modelClass)->getHidden(), true)
            && Schema::hasColumn($table, $requested)
            && in_array($requested, self::selectLabelFields($modelClass), true)
        ) {
            return $requested;
        }

        // A module whose records are called by another column (a task's `title`) says so on its model:
        // const SELECT_LABEL = 'title'. The picker and the global search then show and match it, with no
        // format{Module}() method added to this controller.
        $declared = defined($modelClass.'::SELECT_LABEL') ? constant($modelClass.'::SELECT_LABEL') : null;
        if (is_string($declared) && Schema::hasColumn($table, $declared) && ! in_array($declared, (new $modelClass)->getHidden(), true)) {
            return $declared;
        }

        return Schema::hasColumn($table, 'name') ? 'name' : null;
    }

    /** The columns a picker may show as its label: `name`, the model's SELECT_LABEL, and what the module's list works with. */
    protected static function selectLabelFields(string $modelClass): array
    {
        $module = Str::beforeLast(class_basename($modelClass), 'Model');
        $service = Str::beforeLast($modelClass, '\\')."\\Services\\{$module}ListService";
        $fields = ['name'];
        if (defined($modelClass.'::SELECT_LABEL')) {
            $fields[] = constant($modelClass.'::SELECT_LABEL');
        }
        if (class_exists($service)) {
            $class = new \ReflectionClass($service);
            foreach (['searchableFields', 'filterableFields', 'sortableFields'] as $property) {
                if ($class->hasProperty($property) && $class->getProperty($property)->isStatic()) {
                    $fields = array_merge($fields, (array) $class->getStaticPropertyValue($property, []));
                }
            }
        }

        return array_values(array_filter($fields, 'is_string'));
    }

    /**
     * The `?filter[column]=` allowlist for a picker: the target module's own
     * `{Module}ListService::$filterableFields`, minus any dotted
     * relationship path (can't go into a plain whereIn()) and minus
     * anything the model itself declares `$hidden` -- a module's own
     * $filterableFields can still name a hidden column today (see
     * UsersListService's `password`), so this is the final word regardless
     * of what that list says. A module with no ListService (or none
     * exposing the property) gets an empty allowlist -- every filter on it
     * is refused, not silently accepted.
     */
    protected static function selectFilterableFields(string $modelClass, string $moduleName): array
    {
        $lastSeparator = strrpos($modelClass, '\\');
        $namespace = $lastSeparator === false ? '' : substr($modelClass, 0, $lastSeparator);
        $serviceClass = "{$namespace}\\Services\\{$moduleName}ListService";

        if (! class_exists($serviceClass) || ! property_exists($serviceClass, 'filterableFields')) {
            return [];
        }

        $filterableFields = (new \ReflectionClass($serviceClass))->getStaticPropertyValue('filterableFields', []);
        $hidden = (new $modelClass)->getHidden();

        return array_values(array_filter(
            $filterableFields,
            static fn ($field) => is_string($field) && ! str_contains($field, '.') && ! in_array($field, $hidden, true)
        ));
    }

    /**
     * Record scope seam for a picker (plan 039). Same method_exists()-guarded
     * applyRecordScope() call every native view/edit/delete fetch and every
     * delegation parent fetch already use -- a no-op for a model that isn't
     * location-bearing (or an app whose BaseModel predates the method), so
     * this never changes behavior for anything but a location-bearing model.
     *
     * The Locations picker itself is the one exception: a location has no
     * location_id of its own (it IS one), so it is scoped by id to the
     * user's assigned locations plus their descendants -- the same set the
     * sidebar switcher (GET /profile/locations) lists and the permission gate
     * accepts. Without it every location picker offered locations the user
     * cannot work in.
     */
    public static function scopeToAccessibleLocations(Builder $query, string $modelClass): Builder
    {
        if (is_a($modelClass, LocationsModel::class, true)) {
            $user = auth()->user();

            return $user instanceof UsersModel
                ? $query->whereIn($query->getModel()->getTable().'.id', app(LocationContextService::class)->getUserAccessibleLocations($user, true))
                : $query;
        }

        return method_exists($modelClass, 'applyRecordScope')
            ? $modelClass::applyRecordScope($query)
            : $query;
    }

    /**
     * Register select routes with security middleware
     *
     * SECURITY MIDDLEWARE:
     * - auth:sanctum: Requires authenticated user
     * - throttle:60,1,select: 60 requests per minute per user, counted apart from every other throttled route
     */
    public static function registerRoutes()
    {
        Route::middleware(['auth:sanctum', 'throttle:60,1,select'])
            ->get('/select/{module}', function (Request $request, string $module) {
                $controller = new self;
                $result = $controller->handle($request, $module);

                // handle() returns a plain Helpers::error()/success() array
                // (a 'code' key, never an actual HTTP response) -- returning
                // it bare from this closure let Laravel's default array
                // auto-serialization render EVERY error (403/400/500) as a
                // 200 with an error body, regardless of 'code'. Every other
                // controller in this codebase already wraps this same shape
                // via response()->json($result, $result['code']); this route
                // was the one place that didn't, found live while verifying
                // the new no-'name'-column loud-failure fix actually surfaces
                // as a real HTTP error status.
                return response()->json($result, $result['code'] ?? 200);
            });
    }
}
