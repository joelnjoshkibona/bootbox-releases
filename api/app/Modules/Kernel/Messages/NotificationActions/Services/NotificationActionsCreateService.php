<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationActionsCreateService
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
        // action_key deliberately has NO unique: rule here — the explicit
        // duplicate-key guard in process() below is the only check, and it
        // throws a friendlier, specific ApplicationException message. A
        // unique: rule here would throw Laravel's native ValidationException
        // first (uncaught when this Service is called directly, not via
        // HTTP), pre-empting that guard entirely.
        return validator(
            $data,
            [
                // Same dot-notation shape every existing key already follows
                // (auth.otp_sent, user.registered, ...) -- not enforced by the
                // database, just a guardrail against a key that'd look out of
                // place next to the hardcoded ones.
                'action_key' => ['required', 'string', 'max:200', "regex:/^[a-z0-9]+(\.[a-z0-9_]+)+$/"],
                'label' => ['required', 'string', 'max:200'],
                'module' => ['nullable', 'string', 'max:100'],
                'description' => ['nullable', 'string'],
                'is_active' => ['nullable', 'boolean'],
                'is_subscribable' => ['nullable', 'boolean']],
            [
                'action_key.regex' => __('Action key must look like module.event_name (lowercase, dot-separated), matching every existing key.'),
            ]
        )->validate();
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);

        if (NotificationActionsModel::where('action_key', $validData['action_key'])->exists()) {
            throw new ApplicationException(__('A notification action with key \':key\' already exists.', ['key' => $validData['action_key']]));
        }

        // ->fresh() (not just the in-memory $model) is required here: 'uuid'
        // is a DB-level default expression (see the migration), not something
        // this service sets explicitly, so Eloquent's in-memory copy right
        // after create() doesn't have it populated yet.
        $model = NotificationActionsModel::create($validData)->fresh();
        $model->load('creator', 'updater');

        $data = $this->afterCreate($validData, $model);

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        // Before Create
        $validData['created_by_id'] = Auth::id();
        $validData['is_active'] = $validData['is_active'] ?? true;
        $validData['is_subscribable'] = $validData['is_subscribable'] ?? false;

        return $validData;
    }

    public function afterCreate($validData, NotificationActionsModel $model): NotificationActionsModel
    {
        // After Create
        // No custom field processing
        return $model;
    }
}
