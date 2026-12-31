<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReportsEditService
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
            $model = ($query ?? ReportsModel::query())->where(['uuid' => $validParams['uuid']])->first();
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
            ['type' => ['required', 'string', 'max:30'],
                'params' => ['nullable', 'array'],
                'status' => ['required', 'string', 'max:20'],
                'media_id' => ['nullable', 'file'],
                'error_message' => ['nullable', 'string'],
                'requested_by_id' => ['required', 'integer', 'exists:users,id']],
            []
        )->validate();
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:reports,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in reports.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, ReportsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('Reports not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, ReportsModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();
        if (($validData['media_id'] ?? null) instanceof UploadedFile) {
            $validData['media_id'] = app(MediaService::class)->createFile($validData['media_id'], Auth::id());
        } else {
            unset($validData['media_id']);
        }

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, ReportsModel $model): ReportsModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
