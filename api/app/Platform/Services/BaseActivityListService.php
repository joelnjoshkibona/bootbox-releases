<?php

/**
 * BaseActivityListService.php
 *
 * Abstract base class for all module-specific ActivityListService classes.
 * Extracts common activity history logic to eliminate duplication across 20+ modules.
 *
 * Location: /app/Platform/Services/BaseActivityListService.php
 *
 * Key Features:
 * 1. Static execute() entry point - Called by controllers via ServiceClass::execute()
 * 2. Instance method getActivityHistory() - Retrieves and formats activity logs
 * 3. Smart pagination support - Default 10 items per page
 * 4. Action filtering - Filter by create/update/delete
 * 5. Change calculation - Identifies and formats changed fields
 * 6. User data handling - Loads user info from main database
 * 7. Comprehensive error handling - Graceful exceptions with proper status codes
 *
 * Usage Example:
 * In CountriesActivityListService:
 * class CountriesActivityListService extends BaseActivityListService {
 *     protected function getModelClass(): string {
 *         return CountriesModel::class;
 *     }
 * }
 *
 * In Controller:
 * $result = CountriesActivityListService::execute([
 *     'uuid' => 'abc-123-def',
 *     'page' => 1,
 *     'per_page' => 10,
 *     'action' => 'update'
 * ]);
 * return response()->json($result);
 *
 * API Endpoint Pattern:
 * GET /api/{module}/{uuid}/activity?page=1&per_page=10&action=update
 *
 * @author System
 *
 * @version 1.0
 */

namespace App\Platform\Services;

use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\FieldLabels;
use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

abstract class BaseActivityListService
{
    /**
     * Default items per page for pagination
     */
    private const PER_PAGE = 10;

    /**
     * Fields to exclude from change display
     * (timestamps and internal fields that don't need audit visualization)
     */
    protected const EXCLUDED_FIELDS = [
        'id',
        'uuid',
        'created_at',
        'updated_at',
        'deleted_at',
        'created_by_id',
        'updated_by_id',
        // the sync's own counter, raised by every save: not something the user changed
        'version',
    ];

    /**
     * Subclasses must return their model class name
     *
     * This is the ONLY method each subclass needs to override.
     * Example: return CountriesModel::class;
     *
     * @return string Fully qualified model class name
     */
    abstract protected function getModelClass(): string;

    /** The module the record belongs to, and the reader's words: found once per list. */
    private ?string $module = null;

    private ?ExportText $text = null;

    /**
     * Static entry point for retrieving activity history
     *
     * Called by controllers using the pattern: ServiceClass::execute($params).
     * Validates input, loads the record by UUID, creates a service instance,
     * and retrieves the activity history.
     *
     * @param  array  $params  Parameters including:
     *                         - uuid: string (required) The UUID of the record
     *                         - page: int (optional, default: 1) Page number for pagination
     *                         - per_page: int (optional, default: 10) Items per page
     *                         - action: string (optional) Filter by action: 'create', 'update', 'delete'
     * @return array Response array with 'status', 'code', 'message', and 'data'
     *               Format: ['status' => true/false, 'code' => 200/404/422/500, 'message' => '...', 'data' => [...]]
     */
    public function execute(array $params): array
    {
        try {
            // Validate required parameters
            if (! isset($params['uuid']) || empty(trim((string) $params['uuid']))) {
                return Helpers::error(__('messages.uuid_required'), 422, ['uuid' => __('messages.uuid_required')]);
            }

            // Validate UUID format (36 chars including hyphens)
            $uuid = trim((string) $params['uuid']);
            if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid)) {
                return Helpers::error(__('messages.invalid_uuid'), 422, ['uuid' => __('messages.uuid_invalid')]);
            }

            // Get the model class from the subclass
            $modelClass = (new static)->getModelClass();

            // Load the record by UUID. Record scope seam: an out-of-scope
            // uuid must 404 exactly like a missing one, not surface via the
            // activity feed of a record the acting user cannot otherwise
            // reach at all.
            $record = app(LocationContextService::class)->applyRecordScope($modelClass::query())
                ->where('uuid', $params['uuid'])
                ->firstOrFail();

            // Create service instance and retrieve activity history
            $service = new static;

            return $service->getActivityHistory(
                record: $record,
                page: (int) ($params['page'] ?? 1),
                perPage: (int) ($params['per_page'] ?? self::PER_PAGE),
                actionFilter: $params['action'] ?? null
            );

            // Return formatted response
            //            return Helpers::success($result, __('messages.activity_list_retrieved'), 200);

        } catch (ModelNotFoundException $e) {
            return Helpers::error(__('messages.not_found', ['resource' => 'Record']), 404);
        } catch (\Exception $e) {
            Log::error('Error in '.static::class.'::execute: '.$e->getMessage(), [
                'exception' => $e,
                'params' => $params,
            ]);

            return Helpers::error(__('messages.failed_load_activity'), 500);
        }
    }

    /**
     * Get paginated activity history for a record
     *
     * Retrieves activity logs for the specified record, applies filters,
     * formats entries for frontend consumption, and returns paginated results.
     *
     * Note: per_page is limited to a maximum of 100 items to prevent memory exhaustion.
     * Values exceeding 100 will be reset to PER_PAGE constant (10).
     *
     * @param  Model  $record  The model to get history for
     * @param  int  $page  Current page number (1-based, default: 1)
     * @param  int  $perPage  Items per page (default: 10, max: 100)
     * @param  string|null  $actionFilter  Filter by action: 'create', 'update', 'delete' (optional)
     * @return array Formatted response with data and pagination info
     *               Format:
     *               [
     *               'status' => true,
     *               'data' => [...activity entries...],
     *               'pagination' => [
     *               'current_page' => 1,
     *               'per_page' => 10,
     *               'total' => 45,
     *               'last_page' => 5,
     *               'has_more' => true
     *               ]
     *               ]
     */
    public function getActivityHistory(
        Model $record,
        int $page = 1,
        int $perPage = self::PER_PAGE,
        ?string $actionFilter = null
    ): array {
        try {
            // Validate pagination parameters
            if ($page < 1) {
                $page = 1;
            }
            if ($perPage < 1 || $perPage > 100) {
                $perPage = self::PER_PAGE;
            }

            // Query activity logs for this record
            $query = ActivityLogsModel::query()
                ->where('module', class_basename($record))
                ->where('record_id', (string) $record->id);

            // Apply action filter if provided
            if ($actionFilter && in_array($actionFilter, ['create', 'update', 'delete'], true)) {
                $query->where('action', $actionFilter);
            }

            // Order by newest first (descending by created_at)
            $query->orderBy('created_at', 'desc');

            // Paginate results
            $paginated = $query->paginate($perPage, ['*'], 'page', $page);

            // Batch load user data first (single query for all users needed)
            $userIds = $paginated->pluck('user_id')->filter()->unique();
            $users = [];
            if ($userIds->isNotEmpty()) {
                $users = UsersModel::query()
                    ->whereIn('id', $userIds)
                    ->select(['id', 'name', 'email'])
                    ->get()
                    ->keyBy('id')
                    ->toArray();
            }

            // Transform entries with pre-loaded user data
            $data = $paginated->map(function (ActivityLogsModel $entry) use ($users) {
                return $this->transformEntry($entry, preloadedUser: $users[$entry->user_id] ?? null);
            })->toArray();

            // Return formatted response with pagination info
            return [
                'status' => true,
                'data' => $data,
                'code' => 200,
                'message' => 'Activity List Retrieved',
                'pagination' => [
                    'current_page' => $paginated->currentPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                    'last_page' => $paginated->lastPage(),
                    'has_more' => $paginated->hasMorePages(),
                ],
            ];

        } catch (\Exception $e) {
            Log::error('Error in getActivityHistory: '.$e->getMessage(), [
                'exception' => $e,
                'module' => class_basename($record),
            ]);

            return [
                'status' => false,
                'message' => 'Failed to load activity history',
                'data' => [],
            ];
        }
    }

    /**
     * Get specific activity entry with full change details
     *
     * Called when user expands an activity entry to see full before/after data.
     * Returns the entry with all changed fields including old and new values.
     *
     * @param  int  $activityId  The activity log ID to retrieve
     * @return array Formatted activity entry with full change data
     *               Format:
     *               [
     *               'status' => true,
     *               'data' => [
     *               'id' => 123,
     *               'action' => 'update',
     *               'action_label' => 'Updated',
     *               'user' => [...],
     *               'created_at' => '2026-01-30T12:30:45Z',
     *               'changed_fields' => [
     *               'field_name' => ['old' => '...', 'new' => '...'],
     *               ...
     *               ]
     *               ]
     *               ]
     */
    public function getActivityDetail(int $activityId): array
    {
        try {
            $entry = ActivityLogsModel::find($activityId);

            if (! $entry) {
                return [
                    'status' => false,
                    'message' => __('messages.not_found', ['resource' => 'Activity entry']),
                ];
            }

            return [
                'status' => true,
                'data' => $this->transformEntry($entry, includeFullData: true),
            ];

        } catch (\Exception $e) {
            Log::error('Error in getActivityDetail: '.$e->getMessage(), [
                'exception' => $e,
                'activityId' => $activityId,
            ]);

            return [
                'status' => false,
                'message' => 'Failed to load activity details',
            ];
        }
    }

    /**
     * Transform activity entry for frontend consumption
     *
     * Converts an activity log entry into a formatted array suitable for display.
     * Handles:
     * - User data extraction with fallback for deleted users
     * - Changed fields calculation and formatting
     * - Date formatting (ISO 8601)
     * - Action labeling
     * - Conditional full data inclusion
     *
     * Entry Structure:
     * - id: Activity log ID
     * - action: Action type (create, update, delete)
     * - action_label: Human-readable action name
     * - user: User info [id, name, email]
     * - created_at: Timestamp in ISO 8601 format
     * - changed_fields_count: (update only) Number of changed fields
     * - changed_fields_summary: (update only) List of changed field names (the columns)
     * - changed_fields_labels: (update only) The same fields by the names the module's form gives them, in the
     *   reader's language (FieldLabels); a field with no name is the column in words ("Due date"), never the column
     * - changed_fields: (if includeFullData) Detailed before/after values
     *
     * @param  ActivityLogsModel  $entry  The activity log entry to transform
     * @param  bool  $includeFullData  Whether to include full changed_fields with old/new values (for detail view)
     * @param  array|null  $preloadedUser  Optional pre-loaded user data to avoid N+1 queries
     * @return array Transformed entry data ready for frontend
     */
    private function transformEntry(
        ActivityLogsModel $entry,
        bool $includeFullData = false,
        ?array $preloadedUser = null
    ): array {
        // Use pre-loaded user if provided, otherwise fetch from database
        $user = $preloadedUser ?? $entry->getUser()?->toArray();
        if (! $user) {
            $user = ['id' => $entry->user_id, 'name' => 'Unknown User', 'email' => null];
        }

        // Decode JSON data
        $oldData = json_decode($entry->old_data, true) ?? [];
        $newData = json_decode($entry->new_data, true) ?? [];

        // Calculate changed fields
        $changedFields = $this->calculateChangedFields($oldData, $newData, $entry->action);

        // Build base response
        $response = [
            'id' => $entry->id,
            'action' => $entry->action,
            'action_label' => $this->getActionLabel($entry->action),
            'user' => [
                'id' => $user['id'] ?? null,
                'name' => $user['name'] ?? 'Unknown User',
                'email' => $user['email'] ?? null,
            ],
            'created_at' => $entry->created_at->toIso8601String(),
        ];
        // made acting as someone: "update (acting as Amina Juma)"
        if ($entry->on_behalf_of_user_id) {
            $name = (string) (DB::table('users')->where('id', $entry->on_behalf_of_user_id)->value('name') ?? '');
            $response['on_behalf_of'] = ['id' => (int) $entry->on_behalf_of_user_id, 'name' => $name];
            $response['action_label'] .= " (acting as {$name})";
        }

        // Add summary fields for update actions
        if ($entry->action === 'update') {
            $response['changed_fields_count'] = count($changedFields);
            $response['changed_fields_summary'] = array_keys($changedFields);
            $response['changed_fields_labels'] = $this->labels(array_keys($changedFields));
        }

        // Add full details if requested (for expanded view)
        if ($includeFullData && ! empty($changedFields)) {
            $response['changed_fields'] = $changedFields;
        }

        return $response;
    }

    /**
     * Calculate which fields changed between old and new data
     *
     * Compares old_data and new_data objects and returns only fields that differ.
     * Automatically excludes system fields (id, timestamps, etc.) from comparison.
     *
     * Logic:
     * - Create actions: Returns empty array (everything is new, nothing to compare)
     * - Delete actions: Returns empty array (no comparison needed)
     * - Update actions: Returns fields where old_value !== new_value
     *
     * @param  array  $oldData  State before change (empty for 'create' action)
     * @param  array  $newData  State after change
     * @param  string  $action  The action type: 'create', 'update', 'delete'
     * @return array Changed fields map: ['field_name' => ['old' => ..., 'new' => ...], ...]
     *               Empty array for create/delete actions
     */
    private function calculateChangedFields(
        array $oldData,
        array $newData,
        string $action
    ): array {
        // For creates, no comparison needed (everything is "new")
        if ($action === 'create') {
            return [];
        }

        // For deletes, no comparison needed
        if ($action === 'delete') {
            return [];
        }

        // For updates, find fields that changed
        $changes = [];

        foreach ($newData as $field => $newValue) {
            // Skip excluded system fields
            if (in_array($field, self::EXCLUDED_FIELDS, true)) {
                continue;
            }

            $oldValue = $oldData[$field] ?? null;

            // Only include if value actually changed
            if ($oldValue !== $newValue) {
                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue,
                ];
            }
        }

        return $changes;
    }

    /**
     * The fields by their names on the module's form, in the reader's language: History says "changed Location,
     * Due date", not "location_id, due_date".
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function labels(array $fields): array
    {
        $this->module ??= FieldLabels::moduleOf($this->getModelClass()) ?? '';
        $this->text ??= ExportText::current();

        return array_map(fn (string $field) => FieldLabels::say($this->module, $field, $this->text), $fields);
    }

    /**
     * Get human-readable label for action type
     *
     * Converts action codes to user-friendly labels for display.
     *
     * Mappings:
     * - 'create' => 'Created'
     * - 'update' => 'Updated'
     * - 'delete' => 'Deleted'
     * - Other => Capitalized action name
     *
     * @param  string  $action  The action code: 'create', 'update', 'delete'
     * @return string Human-readable label for the action
     */
    private function getActionLabel(string $action): string
    {
        return match ($action) {
            'create' => 'Created',
            'update' => 'Updated',
            'delete' => 'Deleted',
            default => ucfirst($action),
        };
    }
}
