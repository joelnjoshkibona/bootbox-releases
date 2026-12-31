<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationsEditService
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
            $model = ($query ?? NotificationsModel::query())->where(['uuid' => $validParams['uuid']])->first();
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

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:notifications,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in notifications.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, NotificationsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('Notifications not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, NotificationsModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, NotificationsModel $model): NotificationsModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
