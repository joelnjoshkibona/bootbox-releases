<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Services;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Messages\Notifications\Channels\NotificationChannels;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NotificationMappingsCreateService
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
            ['notification_action_id' => ['required', 'integer', 'exists:notification_actions,id'],
                'mailable_class' => ['required', 'string', 'max:255'],
                'channel' => ['required', 'string', 'max:255', Rule::in(NotificationChannels::keys())],
                'is_active' => ['nullable', 'boolean']],
            []
        )->validate();
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);
        $model = NotificationMappingsModel::create($validData);

        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        // Before Create
        $validData['created_by_id'] = Auth::id();
        $validData['is_active'] = $validData['is_active'] ?? true;

        // Enforce: one mapping per action per channel (across non-deleted records)
        if (NotificationMappingsModel::where('notification_action_id', $validData['notification_action_id'])
            ->where('channel', $validData['channel'])
            ->exists()) {
            throw new ApplicationException(
                __('A mapping for this action and channel already exists. Each action may have only one mailable per channel.')
            );
        }

        return $validData;
    }

    public function afterCreate($validData, NotificationMappingsModel $model): NotificationMappingsModel
    {
        // After Create
        $model->load('action', 'creator', 'updater');

        return $model;
    }
}
