<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Only `type` + `params` are ever client-supplied -- status/media_id/
 * error_message/requested_by_id are server-controlled throughout a report's
 * whole lifecycle (see GenerateReportJob, which is the only other writer).
 * A row starts `pending` and a queued job takes it from there; there is
 * nothing about a report a client should ever set directly on create.
 */
class ReportsCreateService
{
    public const VALID_TYPES = ['access', 'user_activity'];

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
        $validated = validator(
            $data,
            [
                'type' => ['required', 'string', 'in:'.implode(',', self::VALID_TYPES)],
                'params' => ['nullable', 'array'],
                // user_activity needs to know WHOSE activity to report on;
                // access has no per-report target (it aggregates every
                // login), so this rule only fires conditionally.
                'params.user_id' => ['required_if:type,user_activity', 'nullable', 'integer', 'exists:users,id'],
                'params.date_from' => ['nullable', 'date'],
                'params.date_to' => ['nullable', 'date', 'after_or_equal:params.date_from'],
            ],
        )->validate();

        return $validated;
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);
        $model = ReportsModel::create($validData);

        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        $validData['created_by_id'] = Auth::id();
        $validData['requested_by_id'] = Auth::id();
        $validData['status'] = 'pending';

        return $validData;
    }

    public function afterCreate($validData, ReportsModel $model): ReportsModel
    {
        GenerateReportJob::dispatch($model->id);

        return $model;
    }
}
