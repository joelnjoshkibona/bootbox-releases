<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\Rules\AssignableRole;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\UserLocations\Services\UserRemovalService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Operations\ChangeMainRole;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service for managing user location assignments
 *
 * Handles assigning, unassigning, and setting primary locations for users.
 * All operations use database transactions to ensure data consistency.
 *
 * Supported operations via 'operation' param:
 * - 'assign': Assign a location to a user
 * - 'unassign': Remove a location assignment from a user
 * - 'set_primary': Set a location as primary for a user
 * - 'list': Get all locations assigned to a user
 */
class UsersLocationAssignmentService
{
    /**
     * Execute location assignment operation
     *
     * @param  array  $params  Operation parameters containing:
     *                         - operation: string (assign|unassign|set_primary|list)
     *                         - user_uuid: string (required for all operations)
     *                         - location_id: int (required for assign/unassign/set_primary)
     *                         - is_primary: bool (optional for assign)
     * @return array Success response with data
     *
     * @throws ApplicationException on validation failure (422)
     * @throws ModelNotFoundException on record not found (404)
     * @throws \Exception on other errors (500)
     */
    public function execute(array $params): array
    {
        try {
            // CRITICAL: Validate params BEFORE any transaction or database operations
            $validParams = $this->validateParams($params);

            // Determine which operation to perform
            $operation = $validParams['operation'] ?? 'assign';

            return match ($operation) {
                'assign' => $this->assignLocation($validParams),
                'unassign' => $this->unassignLocation($validParams),
                'set_primary' => $this->setPrimaryLocation($validParams),
                'list' => $this->listAssignments($validParams),
                default => throw new ApplicationException("Invalid operation: {$operation}", [])
            };
        } catch (ApplicationException $e) {
            // Pre-existing gap found live (plan 039): validateParams() and the
            // 'default' match arm above threw ApplicationException with no
            // catch anywhere in the call chain, so a bad operation or a
            // rejected location_id (now including AccessibleLocation) 500'd
            // instead of the 422 this class's own docblock promises. Every
            // per-operation method below (assignLocation() etc.) already
            // catches its own ApplicationException the same way -- this is
            // that same contract, just for the validation that runs before
            // any of them.
            return Helpers::error($e->getMessage(), 422, $e->getData());
        }
    }

    /**
     * Assign a location to a user
     *
     * @param  array  $validParams  Validated parameters
     * @return array Success response
     *
     * @throws ApplicationException on validation or business logic errors
     * @throws ModelNotFoundException if user or location not found
     */
    private function assignLocation(array $validParams): array
    {
        DB::beginTransaction();
        try {
            // UUID-based user lookup (standard CRUD pattern)
            $user = UsersInOrganization::reachable()->where('uuid', $validParams['user_uuid'])
                ->firstOrFail();

            // Check for existing assignment
            $existing = UserLocationsModel::where('user_id', $user->id)
                ->where('location_id', $validParams['location_id'])
                ->first();

            if ($existing) {
                throw new ApplicationException('User is already assigned to this location', [
                    'location_id' => 'User is already assigned to this location.',
                ]);
            }

            ChangeMainRole::refuseElsewhere((int) $user->id, $validParams['role_id']);

            // If marking as primary, unmark the other primary in this organization
            if ($validParams['is_primary'] ?? false) {
                UserLocationsModel::where('user_id', $user->id)
                    ->whereIn('location_id', Organizations::locationIdsInOrganizationOf((int) $validParams['location_id']))
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
                app(EffectivePermissionService::class)->bump();
            }

            // Create the assignment
            $assignment = UserLocationsModel::create([
                'user_id' => $user->id,
                'location_id' => $validParams['location_id'],
                'role_id' => $validParams['role_id'],
                'is_primary' => $validParams['is_primary'] ?? false,
                'created_by_id' => auth()->id() ?? UsersModel::SYSTEM,
                'roles' => [],
            ]);

            DB::commit();

            return Helpers::success(
                $assignment->load(['location']),
                'User assigned to location successfully'
            );
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error(__('messages.location_assign_failed'), 500);
        }
    }

    /**
     * Unassign a location from a user
     *
     * @param  array  $validParams  Validated parameters
     * @return array Success response
     *
     * @throws ApplicationException on business logic errors
     * @throws ModelNotFoundException if user not found
     */
    private function unassignLocation(array $validParams): array
    {
        DB::beginTransaction();
        try {
            // UUID-based user lookup (standard CRUD pattern)
            $user = UsersInOrganization::reachable()->where('uuid', $validParams['user_uuid'])
                ->firstOrFail();

            $assignment = UserLocationsModel::where('user_id', $user->id)
                ->where('location_id', $validParams['location_id'])
                ->first();

            if (! $assignment) {
                throw new ApplicationException('User is not assigned to this location', [
                    'location_id' => 'User is not assigned to this location.',
                ]);
            }

            $result = app(UserRemovalService::class)->execute($assignment, __('messages.user_unassigned_location'));
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error(__('messages.location_unassign_failed'), 500);
        }
    }

    /**
     * Set a location as primary for a user
     *
     * @param  array  $validParams  Validated parameters
     * @return array Success response
     *
     * @throws ApplicationException on business logic errors
     * @throws ModelNotFoundException if user not found
     */
    private function setPrimaryLocation(array $validParams): array
    {
        DB::beginTransaction();
        try {
            // UUID-based user lookup (standard CRUD pattern)
            $user = UsersInOrganization::reachable()->where('uuid', $validParams['user_uuid'])
                ->firstOrFail();

            $assignment = UserLocationsModel::where('user_id', $user->id)
                ->where('location_id', $validParams['location_id'])
                ->first();

            if (! $assignment) {
                throw new ApplicationException('User is not assigned to this location', [
                    'location_id' => 'User is not assigned to this location.',
                ]);
            }

            // Unmark the user's other primary assignment in this organization
            UserLocationsModel::where('user_id', $user->id)
                ->whereIn('location_id', Organizations::locationIdsInOrganizationOf((int) $assignment->location_id))
                ->where('is_primary', true)
                ->update(['is_primary' => false]);
            app(EffectivePermissionService::class)->bump();

            // Mark this as primary
            $assignment->update(['is_primary' => true]);

            DB::commit();

            return Helpers::success(
                $assignment->load(['location']),
                'Primary location set successfully'
            );
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error(__('messages.primary_location_failed'), 500);
        }
    }

    /**
     * List all locations assigned to a user
     *
     * @param  array  $validParams  Validated parameters
     * @return array Success response with assignments list
     *
     * @throws ModelNotFoundException if user not found
     */
    private function listAssignments(array $validParams): array
    {
        try {
            // UUID-based user lookup (standard CRUD pattern)
            $user = UsersInOrganization::reachable()->where('uuid', $validParams['user_uuid'])
                ->firstOrFail();

            // Eager load relationships to prevent N+1 queries
            // only this organization's locations: a location elsewhere is out of the location scope
            $assignments = UserLocationsModel::where('user_id', $user->id)
                ->whereHas('location')
                ->with(['location', 'location.locationType', 'location.status', 'role'])
                ->get();

            return Helpers::success($assignments, __('messages.list_retrieved', ['resource' => 'User locations']));
        } catch (ModelNotFoundException $e) {
            return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
        } catch (\Exception $e) {
            Refusals::rethrow($e);

            return Helpers::error(__('messages.user_locations_failed'), 500);
        }
    }

    /**
     * Validate operation parameters
     *
     * @param  array  $params  Parameters to validate
     * @return array Validated parameters
     *
     * @throws ApplicationException if validation fails (422)
     */
    protected function validateParams(array $params): array
    {
        try {
            return validator($params, [
                'operation' => 'required|string|in:assign,unassign,set_primary,list',
                'user_uuid' => 'required|string|exists:users,uuid',
                'location_id' => ['nullable', 'required_unless:operation,list', 'integer', 'exists_in_org:locations,id', ...(class_exists('App\Platform\Rules\AccessibleLocation') ? [new AccessibleLocation] : [])],
                'role_id' => ['nullable', 'required_if:operation,assign', 'integer', 'exists_in_org:roles,id', new AssignableRole],
                'is_primary' => 'nullable|boolean',
            ], [
                'operation.required' => 'The operation field is required.',
                'operation.in' => 'The operation must be one of: assign, unassign, set_primary, list.',
                'user_uuid.required' => 'The user UUID is required.',
                'user_uuid.exists' => 'The specified user does not exist.',
                'location_id.exists' => 'The specified location does not exist.',
                'role_id.required_if' => 'The role_id field is required when assigning a location.',
                'role_id.integer' => 'The role_id must be an integer.',
                'role_id.exists' => 'The selected role does not exist.',
            ])->validate();
        } catch (ValidationException $e) {
            throw new ApplicationException(__('messages.validation_failed'), $e->errors());
        }
    }
}
