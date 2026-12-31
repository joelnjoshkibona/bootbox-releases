<?php

namespace App\Modules\Kernel\Users\UserLocations\Services;

use App\Modules\Kernel\Access\Auth\Permissions\PermissionNameRules;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserLocationsManagePermissionsService
{
    public function execute(array $data, array $params): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            // Record scope seam: firstOrFail() sits inside catch (\Exception) below, which would
            // turn abort()'s HttpException into a 500 -- so this scopes the query itself instead
            // and returns its own 404, the same "not found" an out-of-scope uuid gets everywhere
            // else. No-op in an app without applyRecordScope().
            $userLocationQuery = UserLocationsModel::query();
            if (method_exists(UserLocationsModel::class, 'applyRecordScope')) {
                $userLocationQuery = UserLocationsModel::applyRecordScope($userLocationQuery);
            }
            $userLocation = $userLocationQuery->where('uuid', $validParams['uuid'])->first();
            if (! $userLocation) {
                DB::rollBack();

                return Helpers::error('Record not found', 404);
            }

            $validData = $this->validateData($data);

            $updateData = ['updated_by_id' => auth()->id()];
            if (array_key_exists('granted_permissions', $validData)) {
                $updateData['granted_permissions'] = $validData['granted_permissions'] ?? [];
            }
            if (array_key_exists('denied_permissions', $validData)) {
                $updateData['denied_permissions'] = $validData['denied_permissions'] ?? [];
            }
            $userLocation->update($updateData);

            DB::commit();

            return Helpers::success($userLocation->fresh()->toArray(), __('messages.permissions_updated'));
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error(__('Failed to update location permissions: :reason', ['reason' => $e->getMessage()]), 500);
        }
    }

    protected function validateParams(array $params): array
    {
        try {
            return validator($params, [
                'uuid' => ['required', 'string', 'exists:user_locations,uuid'],
            ])->validate();
        } catch (ValidationException $e) {
            throw new ApplicationException(__('messages.validation_failed'), $e->errors());
        }
    }

    protected function validateData(array $data): array
    {
        try {
            return validator($data, PermissionNameRules::grantsAndDenies())
                ->after(fn ($validator) => PermissionNameRules::rejectGrantedAndDenied($validator, $data))
                ->validate();
        } catch (ValidationException $e) {
            throw new ApplicationException(__('messages.validation_failed'), $e->errors());
        }
    }
}
