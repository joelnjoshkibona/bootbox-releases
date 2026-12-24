<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\Queue\QueueRunRowModel;
use App\Modules\Kernel\System\Queue\Services\QueueRunPresenter;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

class RequestLogsViewService
{
    public function execute(array $params): array
    {
        try {
            $log = RequestLogsModel::query()->where(['uuid' => $params['uuid']])->first();

            if (! $log) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Request log']), 404);
            }

            $data = $log->toArray();

            // Headers, payload and body are stored as JSON text; the details return them as objects.
            foreach (['headers', 'payload', 'response_body'] as $field) {
                $data[$field] = LogJson::decode($log->getRawOriginal($field));
            }
            $data['user'] = $log->user_id ? (array) DB::table('users')->where('id', $log->user_id)->first(['id', 'uuid', 'name', 'email']) : null;

            // Every queue job this request dispatched, live or finished, in the shape of the Queue pages' rows.
            $data['queued_jobs'] = $log->request_id
                ? QueueRunRowModel::history()->with('jobType')->where('request_id', $log->request_id)->orderBy('queued_at')->get()
                    ->map(fn (QueueRunRowModel $run) => QueueRunPresenter::row($run))->all()
                : [];

            return Helpers::success($data, 'Record fetched successfully');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            throw $e;
        }
    }
}
