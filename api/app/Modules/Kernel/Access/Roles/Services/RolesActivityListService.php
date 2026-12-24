<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Platform\Services\BaseActivityListService;

/**
 * GET /roles/{uuid}/activity: the shared activity feed (BaseActivityListService), plus, per update entry, what the
 * History tab needs to say it in words (one save is one entry): the permissions added and removed, and the
 * other fields that changed.
 */
class RolesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return RolesModel::class;
    }

    public function execute(array $params): array
    {
        $result = parent::execute($params);
        if (! ($result['status'] ?? false) || empty($result['data'])) {
            return $result;
        }

        $logs = ActivityLogsModel::query()->whereIn('id', array_column($result['data'], 'id'))->get()->keyBy('id');
        $result['data'] = array_map(function (array $entry) use ($logs) {
            $log = $logs->get($entry['id']);
            if ($entry['action'] !== 'update' || ! $log) {
                return $entry;
            }
            $old = json_decode((string) $log->old_data, true) ?? [];
            $new = json_decode((string) $log->new_data, true) ?? [];
            $before = (array) ($old['permissions'] ?? []);
            $after = (array) ($new['permissions'] ?? []);
            $entry['permissions'] = [
                'added' => array_values(array_diff($after, $before)),
                'removed' => array_values(array_diff($before, $after)),
            ];
            $entry['fields'] = array_values(array_intersect($entry['changed_fields_summary'] ?? [], ['name', 'description', 'status_id']));

            return $entry;
        }, $result['data']);

        return $result;
    }
}
