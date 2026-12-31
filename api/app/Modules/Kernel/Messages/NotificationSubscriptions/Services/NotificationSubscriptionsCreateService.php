<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\Channels\NotificationChannels;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NotificationSubscriptionsCreateService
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
        return validator($data, [
            'notification_action_id' => 'required|integer|exists:notification_actions,id',
            'subscriber_type' => 'required|string|in:'.implode(',', NotificationSubscriptionsModel::SUBSCRIBER_TYPES),
            'subscriber_id' => 'required|integer',
            'location_id' => ['nullable', 'integer', 'exists_in_org:locations,id', ...(class_exists('App\Platform\Rules\AccessibleLocation') ? [new AccessibleLocation] : [])],
            'channels' => 'nullable|array',
            'channels.*' => ['string', Rule::in(NotificationChannels::keys())],
            'is_active' => 'nullable|boolean',
        ])->validate();
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);

        // Validate subscriber exists in the correct table
        if ($validData['subscriber_type'] === 'user') {
            if (! UsersModel::where('id', $validData['subscriber_id'])->exists()) {
                throw new ApplicationException(__('Selected user does not exist.'));
            }
        } elseif ($validData['subscriber_type'] === 'role') {
            if (! RolesModel::where('id', $validData['subscriber_id'])->exists()) {
                throw new ApplicationException(__('Selected role does not exist.'));
            }
        }

        // Enforce unique subscription per action + subscriber
        if (NotificationSubscriptionsModel::where('notification_action_id', $validData['notification_action_id'])
            ->where('subscriber_type', $validData['subscriber_type'])
            ->where('subscriber_id', $validData['subscriber_id'])
            ->exists()) {
            throw new ApplicationException(__('A subscription already exists for this action and subscriber.'));
        }

        // Only allow subscribable actions
        $action = NotificationActionsModel::find($validData['notification_action_id']);
        if (! $action || ! $action->is_subscribable) {
            throw new ApplicationException(__('This notification action does not allow subscriptions.'));
        }

        $model = NotificationSubscriptionsModel::create($validData);
        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        $validData['created_by_id'] = Auth::id();
        $validData['is_active'] = $validData['is_active'] ?? true;

        return $validData;
    }

    public function afterCreate($validData, NotificationSubscriptionsModel $model): NotificationSubscriptionsModel
    {
        // After Create
        // No custom field processing
        return $model;
    }
}
