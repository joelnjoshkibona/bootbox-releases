<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Services;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationMappingsEditService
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
            $model = ($query ?? NotificationMappingsModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, 'Record not found');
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

    /**
     * notification_action_id and channel are intentionally NOT declared here.
     * They form the record's immutable unique key (see protectImmutableFields()
     * below) — omitting their rules means Validator::validate() strips them from
     * the payload before protectImmutableFields() ever runs, so an attempt to
     * change either is silently ignored rather than rejected with a 422. This
     * mirrors the identical NotificationActions.action_key quirk and is
     * deliberate, documented behavior — do not add rules for these two fields.
     */
    protected function validateData(array $data, $model): array
    {
        return validator(
            $data,
            ['mailable_class' => ['nullable', 'string', 'max:255'],
                'is_active' => ['nullable', 'boolean']],
            []
        )->validate();
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:notification_mappings,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in notification_mappings.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, NotificationMappingsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('NotificationMappings not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, NotificationMappingsModel $model)
    {
        // Before Update
        $this->protectImmutableFields($validData, $model);
        $validData['updated_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, NotificationMappingsModel $model): NotificationMappingsModel
    {
        // After Update
        $model->load(['action', 'creator', 'updater']);

        return $model;
    }

    /**
     * action and channel are immutable — they form the unique key. Per the
     * docblock on validateData() above, notification_action_id/channel already
     * have no validation rule, so $validData never actually contains them by
     * the time this runs — this guard is a documented no-op for those two
     * fields today (mirrors NotificationActions.action_key), kept in place in
     * case validation rules for them are ever intentionally added later.
     */
    protected function protectImmutableFields(array &$validData, NotificationMappingsModel $model): void
    {
        $immutableFields = ['id', 'uuid', 'created_at', 'created_by_id', 'notification_action_id', 'channel'];

        foreach ($immutableFields as $field) {
            if (isset($validData[$field]) && (string) $validData[$field] !== (string) $model->{$field}) {
                throw new ApplicationException("Cannot change {$field} field — this field is immutable");
            }
            unset($validData[$field]);
        }
    }
}
