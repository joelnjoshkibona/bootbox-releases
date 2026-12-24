<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationActionsEditService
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
            $model = ($query ?? NotificationActionsModel::query())->where(['uuid' => $validParams['uuid']])->firstOrFail();
            $inlineData = [];

            $validData = $this->validateData($data, $model);
            $this->protectImmutableFields($validData, $model);
            $result = $this->process($validData, $validParams, $model, $inlineData);
            DB::commit();

            return $result;
        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return Helpers::error('Notification action not found.', 404);
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * action_key deliberately has NO validation rule here — Laravel's
     * validate() only returns declared rule keys, so any submitted
     * action_key is silently dropped before protectImmutableFields() ever
     * sees it. Changing action_key after creation would silently break
     * notification dispatch (see the comment at the top of Routes/api.php),
     * so it's made immutable by omission rather than by rejection — see
     * test_edit_silently_ignores_attempt_to_change_action_key.
     */
    protected function validateData(array $data, $model): array
    {
        $validated = validator(
            $data,
            ['label' => ['nullable', 'string', 'max:200'],
                'module' => ['nullable', 'string', 'max:100'],
                'description' => ['nullable', 'string'],
                'is_active' => ['nullable', 'boolean'],
                'is_subscribable' => ['nullable', 'boolean']],
            []
        )->validate();

        return array_filter($validated, fn ($value) => $value !== null);
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:notification_actions,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in notification_actions.',
            ]
        )->validate();
    }

    /**
     * Belt-and-suspenders guard against overwriting fields the client
     * should never be able to change directly (id/uuid/created_at/
     * created_by_id/action_key). Currently a no-op in practice since none
     * of these are declared in validateData()'s rules, so $validated never
     * contains them to begin with — kept as explicit, self-documenting
     * protection in case validateData()'s rules ever change.
     */
    protected function protectImmutableFields(array &$validated, NotificationActionsModel $record): void
    {
        $immutableFields = ['id', 'uuid', 'created_at', 'created_by_id', 'action_key'];
        foreach ($immutableFields as $field) {
            if (isset($validated[$field]) && (string) $validated[$field] !== (string) $record->{$field}) {
                throw new ApplicationException("Cannot change {$field} field — this field is immutable");
            }
            unset($validated[$field]);
        }
    }

    public function process(array $validData, array $validParams, NotificationActionsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('NotificationActions not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $model = $model->fresh();
        $model->load(['creator', 'updater', 'mappings']);
        $data = $this->afterUpdate($data, $validParams, $model);

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, NotificationActionsModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, NotificationActionsModel $model): NotificationActionsModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
