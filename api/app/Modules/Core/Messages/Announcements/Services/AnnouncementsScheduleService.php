<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Cron\CronExpression;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AnnouncementsScheduleService
{
    public function execute(array $data, array $params): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = AnnouncementsModel::where('uuid', $validParams['uuid'])->first();
            if (! $model) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Record']), 404);
            }
            $validData = $this->validateData($data);
            $result = $this->process($validData, $model);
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

    protected function validateParams(array $params): array
    {
        return validator($params, [
            'uuid' => ['required', 'string', 'exists:announcements,uuid'],
        ])->validate();
    }

    protected function validateData(array $data): array
    {
        $mode = $data['mode'] ?? 'once';

        if ($mode === 'recurring') {
            $validated = validator($data, [
                'mode' => ['required', 'in:once,recurring'],
                'cron_expression' => ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
                    try {
                        new CronExpression($value);
                    } catch (\Exception $e) {
                        $fail(__('The cron expression is not valid.'));
                    }
                }],
            ])->validate();
        } else {
            $validated = validator($data, [
                'mode' => ['nullable', 'in:once,recurring'],
                'scheduled_at' => ['required', 'date', 'after:now'],
            ])->validate();
        }

        $validated['mode'] = $mode;

        return $validated;
    }

    public function process(array $validData, AnnouncementsModel $model): array
    {
        if (! in_array($model->status, ['draft', 'scheduled'])) {
            throw new ApplicationException(__('Only draft or scheduled announcements can be scheduled.'));
        }

        if ($validData['mode'] === 'recurring') {
            $nextRunAt = (new CronExpression($validData['cron_expression']))
                ->getNextRunDate('now', 0, false, config('app.timezone'));

            $model->update([
                'status' => 'scheduled',
                'is_recurring' => true,
                'cron_expression' => $validData['cron_expression'],
                'scheduled_at' => null,
                'next_run_at' => $nextRunAt,
                'updated_by_id' => Auth::id(),
            ]);
        } else {
            $model->update([
                'status' => 'scheduled',
                'is_recurring' => false,
                'cron_expression' => null,
                'scheduled_at' => $validData['scheduled_at'],
                'next_run_at' => $validData['scheduled_at'],
                'updated_by_id' => Auth::id(),
            ]);
        }

        return Helpers::success($model->fresh()->toArray(), __('messages.scheduled', ['resource' => 'Announcement']));
    }
}
