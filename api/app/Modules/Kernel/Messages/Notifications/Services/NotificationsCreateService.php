<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationsCreateService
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
            ['recipient_user_id' => ['nullable', 'integer'],
                'recipient_email' => ['nullable', 'string', 'max:150'],
                'notification_action_id' => ['nullable', 'integer', 'exists:notification_actions,id'],
                'template_code' => ['nullable', 'string', 'max:100'],
                'channel' => ['nullable', 'string', 'max:20'],
                'location_id' => ['nullable', 'integer', 'exists_in_org:locations,id'],
                'subject' => ['nullable', 'string', 'max:255'],
                'body_html' => ['nullable', 'string'],
                'body_text' => ['nullable', 'string'],
                'attachments_json' => ['nullable', 'string'],
                'data' => ['nullable', 'array'],
                'status_id' => ['nullable', 'integer', 'exists:statuses,id'],
                'dispatch_status' => ['required', 'string', 'max:20'],
                'error_message' => ['nullable', 'string'],
                'queued_at' => ['nullable', 'date'],
                'sent_at' => ['nullable', 'date'],
                'read_at' => ['nullable', 'date'],
                'failed_at' => ['nullable', 'date'],
                'bounced_at' => ['nullable', 'date'],
                'attempt_count' => ['required', 'integer']],
            []
        )->validate();
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);
        $model = NotificationsModel::create($validData);

        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        // Before Create
        $validData['created_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterCreate($validData, NotificationsModel $model): NotificationsModel
    {
        // After Create
        // No custom field processing
        return $model;
    }
}
