<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

class ErrorLogsViewService
{
    public function execute(array $params): array
    {
        try {
            $log = ErrorLogsModel::query()->where(['uuid' => $params['uuid']])->first();

            if (! $log) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Error log']), 404);
            }

            $data = $log->toArray();
            $data['context'] = LogJson::decode($log->context);
            // The request this error happened in, so the details can link to it (and its timeline).
            $data['request_log_uuid'] = $log->request_id ? RequestLogsModel::query()->where('request_id', $log->request_id)->value('uuid') : null;

            return Helpers::success($data, 'Record fetched successfully');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            throw $e;
        }
    }
}
