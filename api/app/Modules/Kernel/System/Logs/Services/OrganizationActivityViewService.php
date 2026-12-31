<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

/** GET /activity/{uuid}/view (ActivityLogs.view): one entry of the current organization; another organization's is a 404. */
class OrganizationActivityViewService
{
    public function execute(array $params): array
    {
        $log = app(OrganizationActivityListService::class)->scope()->where('uuid', $params['uuid'])->first();
        if (! $log) {
            return Helpers::error(__('messages.not_found', ['resource' => 'Activity entry']), 404);
        }

        $user = $log->user_id ? DB::table('users')->where('id', $log->user_id)->first(['uuid', 'name']) : null;

        return Helpers::success([
            ...app(OrganizationActivityListService::class)->present($log, $user),
            'type' => $log->type,
            'old_data' => $this->asObject(ActivityLogsPresenter::readable($log, $log->old_data)),
            'new_data' => $this->asObject(ActivityLogsPresenter::readable($log, $log->new_data)),
            'changes' => array_values(array_filter(ActivityLogsPresenter::changes($log), fn ($c) => ! in_array($c['field'], ActivityLogsPresenter::hidden($log), true))),
        ], 'Record fetched successfully');
    }

    /** An empty array would serialize as a JSON list; the contract is an object (or null when there is no data). */
    private function asObject(?array $data): array|object|null
    {
        return $data === [] ? (object) [] : $data;
    }
}
