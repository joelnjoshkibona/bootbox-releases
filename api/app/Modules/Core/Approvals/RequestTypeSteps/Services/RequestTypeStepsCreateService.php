<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Services;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypeStepsRules;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestTypeStepsCreateService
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
            if (empty($validData['approver_role_ids']) && empty($validData['approver_permission_ids']) && empty($validData['approver_user_ids'])) {
                throw ValidationException::withMessages([
                    'approver_user_ids' => [__('Every step needs at least one role, permission, or user who can approve it.')],
                ]);
            }
            $validData['approver_combinator'] = RequestTypeStepsRules::normalizeCombinator($validData);
            if (! empty($params)) {
                $validData = array_merge($validData, $params);
            }
            $result = $this->process($validData, $inlineData);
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

    protected function validateData(array $data): array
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

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);
        $model = RequestTypeStepsModel::create($validData);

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

    public function afterCreate($validData, RequestTypeStepsModel $model): RequestTypeStepsModel
    {
        // After Create
        // No custom field processing
        return $model;
    }
}
