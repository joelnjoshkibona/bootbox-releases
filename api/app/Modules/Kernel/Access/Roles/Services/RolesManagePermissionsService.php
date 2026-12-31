<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RolesManagePermissionsService
{
    public function execute(array $params): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $role = RolesModel::where('uuid', $validParams['uuid'])->firstOrFail();
            $validData = $this->validateData($validParams);

            $held = ActionGate::holdsSave(app(RolesUpdatePermissionsService::class), ['permissions' => array_values(array_unique($validData['permissions'] ?? []))], ['uuid' => $role->uuid], $role, as: ['Roles', 'edit']);
            if ($held !== null) {
                DB::commit();

                return $held; // it waits for approval: nothing is saved
            }

            // The submitted set is the full set: names are stored as sent, de-duplicated. The
            // Dashboard defaults are a starting point on create only, so "Remove All" really empties.
            $role = MainRoles::saveSet($role, array_values(array_unique($validData['permissions'] ?? [])), auth()->id());
            app(EffectivePermissionService::class)->bump();

            DB::commit();

            return Helpers::success($role->fresh()->toArray(), __('messages.permissions_updated'));
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return Helpers::error(__('messages.not_found', ['resource' => 'Role']), 404);
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error(__('Failed to update role permissions: :reason', ['reason' => $e->getMessage()]), 500);
        }
    }

    protected function validateData(array $data): array
    {
        try {
            return validator($data, [
                // Nullable, not required: an empty/omitted array is valid
                // input — see the default-permission union in execute().
                'permissions' => ['nullable', 'array'],
                'permissions.*' => ['required', 'string', 'exists:permissions,name'],
            ])->validate();
        } catch (ValidationException $e) {
            throw new ApplicationException(__('messages.validation_failed'), $e->errors());
        }
    }

    protected function validateParams(array $params): array
    {
        try {
            return validator($params, [
                'uuid' => ['required', 'string', 'exists_in_org:roles,uuid'],
                // Nullable, not required: an empty/omitted array is valid
                // input — see the default-permission union in execute().
                'permissions' => ['nullable', 'array'],
            ])->validate();
        } catch (ValidationException $e) {
            throw new ApplicationException(__('messages.validation_failed'), $e->errors());
        }
    }
}
