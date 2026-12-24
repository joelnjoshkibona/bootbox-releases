<?php

namespace App\Platform\Models\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * HasActivityHistory Trait
 *
 * Provides activity history retrieval functionality for any CRUD module.
 * Eliminates code duplication by centralizing the activityHistory() method
 * used by 24+ controller classes.
 *
 * Usage Example:
 * ```php
 * class CountriesController extends Controller
 * {
 *     use HasActivityHistory;
 *
 *     protected string $activityServiceClass = CountriesActivityListService::class;
 *
 *     // activityHistory() method is automatically available
 * }
 * ```
 *
 * The trait dynamically resolves the activity service class from the controller's
 * $activityServiceClass property, making it flexible for different modules while
 * maintaining a single implementation.
 *
 * Endpoint Pattern: GET /api/{module}/{uuid}/activity?page=1&per_page=10&action=update
 *
 * @author System Architecture
 *
 * @version 1.0.0
 */
trait HasActivityHistory
{
    /**
     * Retrieve the activity history for a specific record.
     *
     * Fetches the audit trail showing all changes made to a record, including who made
     * the change, when, and what was changed. Supports pagination and filtering by action type.
     *
     * This method extracts query parameters, delegates to the module's activity service,
     * and returns a standardized JSON response with pagination metadata.
     *
     * Endpoint: GET /api/{module}/{uuid}/activity
     *
     * Query Parameters (Optional):
     * - page (int): Page number for pagination. Default: 1. Must be >= 1.
     * - per_page (int): Number of entries per page. Default: 10. Max: 100.
     * - action (string): Filter by action type. Valid values: 'create', 'update', 'delete'.
     *
     * Response Format (200 OK):
     * ```json
     * {
     *   "status": true,
     *   "code": 200,
     *   "message": "Activity history retrieved successfully",
     *   "data": {
     *     "activities": [
     *       {
     *         "id": "uuid-string",
     *         "action": "update",
     *         "description": "Updated field_name from old_value to new_value",
     *         "performed_by": "user_uuid",
     *         "performed_by_name": "User Name",
     *         "timestamp": "2026-01-30T10:30:45Z",
     *         "changes": {
     *           "field_name": {
     *             "old": "old_value",
     *             "new": "new_value"
     *           }
     *         }
     *       }
     *     ],
     *     "pagination": {
     *       "current_page": 1,
     *       "per_page": 10,
     *       "total": 45,
     *       "last_page": 5,
     *       "has_more": true
     *     }
     *   }
     * }
     * ```
     *
     * Error Response (404):
     * ```json
     * {
     *   "status": false,
     *   "code": 404,
     *   "message": "Record not found",
     *   "data": null
     * }
     * ```
     *
     * @param  Request  $request  The HTTP request containing query parameters
     * @param  string  $uuid  The UUID of the record to fetch activity history for
     * @return JsonResponse JSON response containing activity history, pagination data,
     *                      and HTTP status code
     *
     * @example
     * // GET /api/countries/550e8400-e29b-41d4-a716-446655440000/activity?page=2&per_page=20
     * // Returns activity history for countries record with pagination
     * @example
     * // GET /api/countries/550e8400-e29b-41d4-a716-446655440000/activity?action=update
     * // Returns only 'update' actions for the record
     */
    public function activityHistory(Request $request, string $uuid): JsonResponse
    {
        // Resolve the activity service class from the controller property
        $serviceClass = $this->activityServiceClass;

        // Extract query parameters with sensible defaults
        // Page defaults to 1, per_page to 10, action is optional (null means no filter)
        $params = [
            'uuid' => $uuid,
            'page' => (int) $request->query('page', 1),
            'per_page' => (int) $request->query('per_page', 10),
            'action' => $request->query('action'),
        ];

        // Invoke the service with parameters and receive standardized response array
        $result = app($serviceClass)->execute($params);

        // Return JSON response with the HTTP status code from the service result
        return response()->json($result, $result['code']);
    }
}
