<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\Services\Profile\SignInDetailsChanges;
use App\Modules\Kernel\Access\Roles\Rules\AssignableRole;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Operations\ChangeMainRole;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Forms\DeclaredFields;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UsersEditService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). A uuid that
     *                               exists but doesn't match the scope naturally 404s here — no
     *                               separate ownership check needed. Defaults to a fresh, unscoped
     *                               query when omitted.
     */
    public function execute(array $data, array $params, ?Builder $query = null)
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = ($query ?? UsersInOrganization::reachable())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
            }
            $inlineData = [];

            $validData = $this->validateData($data, $model);
            $result = $this->process($validData, $validParams, $model, $inlineData);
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

    protected function validateData(array $data, $model): array
    {
        return validator(
            $data,
            ['name' => ['required', 'string', 'max:255'],
                'username' => ['required', 'string', 'max:255', "unique:users,username,{$model->id}"],
                'email' => ['nullable', 'string', 'max:255', "unique:users,email,{$model->id}"],
                'phone' => ['nullable', 'string', 'max:255', "unique:users,phone,{$model->id}"],
                // nullable, not required: the generic Edit form is not the
                // sanctioned password-change flow (see UsersForceResetPasswordService
                // for that, which deactivates the account and emails a reset link) --
                // beforeUpdate() below drops an empty value so it never overwrites
                // the existing hash.
                'password' => ['nullable', 'string', 'max:255'],
                'status_id' => ['required', 'integer', 'exists:statuses,id'],
                'role_id' => ['nullable', 'integer', 'exists_in_org:roles,id', new AssignableRole],
                ...DeclaredFields::rules('Users')], // fields other modules add to a user (module.json record_fields)
            // password_set_at and last_logged_in_at are deliberately absent
            // from these rules: validate() only returns declared keys, so any
            // client-submitted value for them is silently dropped before it
            // ever reaches $validData. Both are backend-computed --
            // password_set_at by the real password-set/reset flows
            // (NewPasswordService / UserInvitationsSetPasswordService),
            // last_logged_in_at by the login flow (ConfirmOtpService) --
            // accepting a client value for either (previously validated as
            // plain nullable/date) let an admin persist an arbitrary value the
            // system itself is supposed to be the sole writer of. status_id
            // stays editable here (unlike Create) since the generic Edit form
            // genuinely applies it via $model->update($data) below, with no
            // override. Found + fixed live 2026-08-10.
            []
        )->validate();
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

    public function process(array $validData, array $validParams, UsersModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('Users not found.');
        }
        $data = DeclaredFields::resolve('Users', $this->beforeUpdate($validData, $validParams, $model), $model);

        // Extract role_id before user update (role_id is not a users column)
        $roleId = $data['role_id'] ?? null;
        unset($data['role_id']);

        ChangeMainRole::refuseElsewhere((int) $model->id, $roleId);

        app(SignInDetailsGuard::class)->check($model, $data);

        $before = $model->only(['email', 'phone', 'username']);
        $model->update($data);
        // The user is told at the address they had, so an administrator's change is never silent.
        app(SignInDetailsChanges::class)->tell($model, $before, true);

        // The main role is one for the whole organization, and only for this one: another organization's stays as it is.
        if (! empty($roleId)) {
            $rows = CurrentOrganization::instance()->id() !== null
                ? UsersInOrganization::rows((int) $model->id)
                : UserLocationsModel::query()->where('user_id', $model->id)->where('is_primary', true);
            // each row saved, not a mass update: the cached rights are dropped and the history written by the model's events
            $rows->get()->each->update(['role_id' => $roleId, 'updated_by_id' => Auth::id()]);
        }

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, UsersModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();
        // Password is optional on edit -- an empty/omitted value must never
        // overwrite the existing hash (UsersModel casts 'password' => 'hashed',
        // so Hash::make('') would otherwise silently lock the user out).
        if (empty($validData['password'])) {
            unset($validData['password']);
        }

        return $validData;
    }

    public function afterUpdate($data, array $validParams, UsersModel $model): UsersModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
