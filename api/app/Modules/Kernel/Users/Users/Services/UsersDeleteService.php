<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class UsersDeleteService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $data, array $params, ?Builder $query = null)
    {
        if (($held = ActionGate::holdsDelete($this, $params, $query)) !== null) {
            return $held; // it waits for approval
        }
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = ($query ?? UsersInOrganization::reachable())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, 'Record not found');
            }
            $result = $this->process($data, $validParams, $model);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:users,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in users.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, UsersModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('Users not found.');
        }

        $model->delete();

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete($data, array $validParams, UsersModel $model)
    {
        // Rule 1: Check if this is a system or developer user (protected users)
        if ($model->id == UsersModel::SYSTEM || $model->id == UsersModel::DEVELOPER) {
            throw new ApplicationException(
                'Cannot delete system or developer users. These are protected accounts.'
            );
        }

        // Rule 2: Check if this is the last admin user
        if ($this->isLastAdminUser($model)) {
            throw new ApplicationException(
                'Cannot delete the last administrator user. Create another admin first.'
            );
        }

        // Rule 3: Check UserLocations (roles and permissions now live as JSON columns on user_locations rows)
        $userLocationsCount = UserLocationsModel::where('user_id', $model->id)->count();
        if ($userLocationsCount > 0) {
            throw new ApplicationException(
                "Cannot delete user. {$userLocationsCount} location assignment(s) exist. ".
                'Remove location assignments first.'
            );
        }

        // Rule 4: Check if user has created any records
        $createdRecordsCount = $this->getCreatedRecordsCount($model);
        if ($createdRecordsCount > 0) {
            throw new ApplicationException(
                "Cannot delete user. {$createdRecordsCount} record(s) were created by this user. ".
                'Consider reassigning ownership or soft-deleting the user instead.'
            );
        }

        // Rule 5: Check if user has updated any records
        $updatedRecordsCount = $this->getUpdatedRecordsCount($model);
        if ($updatedRecordsCount > 0) {
            throw new ApplicationException(
                "Cannot delete user. {$updatedRecordsCount} record(s) were last updated by this user. ".
                'Consider soft-deleting the user instead.'
            );
        }

        return $data;
    }

    public function afterDelete($data, array $validParams, UsersModel $model)
    {
        // After Delete

        return $data;
    }

    /**
     * Check if this user is the last admin user.
     *
     * Mirrors UsersDeleteCheckService::isLastAdminUser() exactly — the two
     * must stay in sync so the delete-check preview always matches what an
     * actual delete attempt enforces.
     */
    protected function isLastAdminUser(UsersModel $user): bool
    {
        // Find the admin role. The roles table has no "code" column
        // (see create_roles_table migration: name, description, role_type,
        // status_id, permissions), so match on name only.
        $adminRole = RolesModel::where('name', 'Administrator')->first();

        if (! $adminRole) {
            return false;
        }

        // Check if this user has the admin role at any location. A location
        // row's roles live as its scalar `role_id` column (primary role)
        // plus a flat `roles` JSON array of extra role ids — not an array
        // of {role_id: ...} objects — so check both via getAllRoleIds().
        $userLocations = UserLocationsModel::where('user_id', $user->id)->get();
        $hasAdminRole = false;
        foreach ($userLocations as $ul) {
            if (in_array((int) $adminRole->id, $ul->getAllRoleIds(), true)) {
                $hasAdminRole = true;
                break;
            }
        }

        if (! $hasAdminRole) {
            return false;
        }

        // Count other users with admin role at any location
        $otherAdminCount = UserLocationsModel::where('user_id', '!=', $user->id)
            ->whereJsonContains('roles', (int) $adminRole->id)
            ->count();

        return $otherAdminCount === 0;
    }

    protected function getCreatedRecordsCount(UsersModel $user): int
    {
        $count = 0;

        // Check users created by this user
        $count += UsersModel::where('created_by_id', $user->id)->count();

        // Check user locations created by this user
        $count += UserLocationsModel::where('created_by_id', $user->id)->count();

        return $count;
    }

    protected function getUpdatedRecordsCount(UsersModel $user): int
    {
        $count = 0;

        // Check users updated by this user (excluding self)
        $count += UsersModel::where('updated_by_id', $user->id)
            ->where('id', '!=', $user->id)
            ->count();

        // Check user locations updated by this user
        $count += UserLocationsModel::where('updated_by_id', $user->id)->count();

        return $count;
    }
}
