<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

/** GET /logs/activity/{uuid}/view (Logs.view, platform only): one entry of any organization, with its old and new data and, for an update, what changed. */
class ActivityLogsViewService
{
    public function execute(array $params): array
    {
        try {
            $log = ActivityLogsModel::query()->where(['uuid' => $params['uuid']])->first();

            if (! $log) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Activity log']), 404);
            }

            $user = $log->user_id ? DB::table('users')->where('id', $log->user_id)->first(['id', 'uuid', 'name', 'email']) : null;
            $organization = $log->organization_id ? DB::table('locations')->where('id', $log->organization_id)->first(['uuid', 'name']) : null;

            $data = $log->toArray();
            $data['user'] = $user ? (array) $user : null;
            $data['organization'] = $organization ? (array) $organization : null;
            $data['summary'] = ActivityLogsPresenter::summary($log);
            $data['old_data'] = LogJson::decode($log->getRawOriginal('old_data'));
            $data['new_data'] = LogJson::decode($log->getRawOriginal('new_data'));
            $data['changes'] = ActivityLogsPresenter::changes($log);

            return Helpers::success($data, 'Record fetched successfully');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            throw $e;
        }
    }
}
