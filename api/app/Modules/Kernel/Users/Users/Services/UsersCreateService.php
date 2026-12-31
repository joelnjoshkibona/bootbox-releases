<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Roles\Rules\AssignableRole;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\Operations\ChangeMainRole;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Forms\DeclaredFields;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UsersCreateService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Server-forced field overrides, merged into $validData
     *                         AFTER validateData() runs. Always wins over whatever the client sent
     *                         for the same key, and survives even when this class's own validation
     *                         rules don't declare that column at all (Laravel's validate() only
     *                         returns declared rule keys — a pre-validation merge alone can't
     *                         guarantee that). Used by delegation services to force a parent-scope
     *                         FK; empty for every other caller today.
     */
    public function execute(array $data, array $params = [])
    {
        DB::beginTransaction();
        try {
            $inlineData = [];

            $validData = $this->validateData($data);
            if (! empty($params)) {
                $validData = array_merge($validData, $params);
            }
            $result = $this->process($validData, $inlineData);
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

    protected function validateData(array $data): array
    {
        return validator(
            $data,
            ['name' => ['required', 'string', 'max:255'],
                'username' => ['required', 'string', 'max:255', 'unique:users,username'],
                'location_id' => ['required', 'integer', 'exists_in_org:locations,id', ...(class_exists('App\Platform\Rules\AccessibleLocation') ? [new AccessibleLocation] : [])],
                'role_id' => ['required', 'integer', 'exists_in_org:roles,id', new AssignableRole],
                'email' => ['nullable', 'string', 'max:255', 'unique:users,email'],
                'phone' => ['nullable', 'string', 'max:255', 'unique:users,phone'],
                // nullable, not required: beforeCreate() always overwrites this
                // with a server-generated unusable temp password (invitation-based
                // onboarding) -- the client never collects or submits one.
                'password' => ['nullable', 'string', 'max:255'],
                ...DeclaredFields::rules('Users')], // fields other modules add to a user (module.json record_fields)
            // password_set_at, status_id, and last_logged_in_at are deliberately
            // absent from these rules: validate() only returns declared keys, so
            // any client-submitted value for them is silently dropped before it
            // ever reaches $validData. All three are backend-computed --
            // password_set_at by the real password-set/reset flows,
            // last_logged_in_at by the login flow, status_id forced to PENDING
            // by beforeCreate() below for the invitation flow -- accepting a
            // client value for any of them (previously validated as plain
            // nullable/date/exists) let an admin persist an arbitrary value the
            // system itself is supposed to be the sole writer of. Found + fixed
            // live 2026-08-10.
            [
                'location_id.required' => __('The Location field is required.'),
                'location_id.exists' => __('The selected Location does not exist.'),
                'role_id.required' => __('The Role field is required.'),
                'role_id.exists' => __('The selected Role does not exist.'),
            ]
        )->validate();
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = DeclaredFields::resolve('Users', $this->beforeCreate($validData));

        // Extract location/role data before creating user (not user table columns)
        $locationId = $validData['location_id'];
        $roleId = $validData['role_id'];
        unset($validData['location_id'], $validData['role_id']);
        if ($why = ChangeMainRole::refusalForNew($roleId)) {
            throw new ApplicationException($why, ['role_id' => $why]);
        }

        $model = UsersModel::create($validData);

        // Create user_locations record with the role as primary location
        UserLocationsModel::create([
            'user_id' => $model->id,
            'location_id' => $locationId,
            'is_primary' => true,
            'role_id' => $roleId,
            'roles' => [],
            'created_by_id' => Auth::id() ?? UsersModel::SYSTEM,
        ]);

        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        // Before Create
        $validData['created_by_id'] = Auth::id();

        // Always set an unusable temporary password
        $validData['password'] = Hash::make(Str::random(32));

        // Set status to PENDING for invitation flow
        $validData['status_id'] = StatusesModel::PENDING;

        return $validData;
    }

    public function afterCreate($validData, UsersModel $model): UsersModel
    {
        // an invitation, when the product sends them
        try {
            app(Invitations::class)->send($model->id);
        } catch (\Throwable $e) {
            Log::warning('Failed to send invitation for user #'.$model->id.': '.$e->getMessage());
        }

        return $model;
    }
}
