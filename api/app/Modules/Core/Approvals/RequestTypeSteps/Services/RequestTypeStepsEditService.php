<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Services;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypeStepsRules;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestTypeStepsEditService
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
            $baseQuery = $query ?? RequestTypeStepsModel::query();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(RequestTypeStepsModel::class, 'applyRecordScope')) {
                $baseQuery = RequestTypeStepsModel::applyRecordScope($baseQuery);
            }
            $model = $baseQuery->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                $notFoundCode = method_exists(RequestTypeStepsModel::class, 'isLocationBearing') && RequestTypeStepsModel::isLocationBearing() ? 422 : 404;
                abort($notFoundCode, __('Record not found'));
            }
            $inlineData = [];

            $validData = $this->validateData($data, $model);
            if (empty($validData['approver_role_ids']) && empty($validData['approver_permission_ids']) && empty($validData['approver_user_ids'])) {
                throw ValidationException::withMessages([
                    'approver_user_ids' => [__('Every step needs at least one role, permission, or user who can approve it.')],
                ]);
            }
            $validData['approver_combinator'] = RequestTypeStepsRules::normalizeCombinator($validData);
            $result = $this->process($validData, $validParams, $model, $inlineData);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();

            return Helpers::error('This record conflicts with an existing one (duplicate value for a unique field or field combination).', 422);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data, $model): array
    {
        return validator(
            $data,
            ['request_type_id' => ['required', 'integer', 'exists_in_org:request_types,id'],
                'step_no' => ['required', 'integer', 'min:1'],
                'name' => ['nullable', 'string', 'max:120'],
                'approver_role_ids' => ['nullable', 'array'],
                'approver_role_ids.*' => ['integer', 'exists_in_org:roles,id'],
                'approver_permission_ids' => ['nullable', 'array'],
                'approver_permission_ids.*' => ['integer', 'exists:permissions,id'],
                'approver_user_ids' => ['nullable', 'array'],
                'approver_user_ids.*' => ['integer', 'exists:users,id'],
                'approver_combinator' => ['nullable', 'string', 'in:or,and'],
                'required_approvals' => ['required', 'integer', 'min:1']],
            []
        )->validate();
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:request_type_steps,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in request_type_steps.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, RequestTypeStepsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('RequestTypeSteps not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, RequestTypeStepsModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, RequestTypeStepsModel $model): RequestTypeStepsModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
