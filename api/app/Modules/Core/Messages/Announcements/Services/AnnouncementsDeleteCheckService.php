<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

class AnnouncementsDeleteCheckService
{
    public function execute(array $params): array
    {
        try {
            if (empty($params['uuid'])) {
                throw new ApplicationException(__('messages.uuid_required'));
            }
            $record = AnnouncementsModel::where('uuid', $params['uuid'])->first();
            if (! $record) {
                throw new ApplicationException(__('messages.not_found', ['resource' => 'Record']));
            }

            $relationships = $this->getActiveRelationships($record);
            $canDelete = empty($relationships) && $record->isDraft();

            return Helpers::success([
                'record' => $record->toArray(),
                'relationships' => $relationships,
                'can_delete' => $canDelete,
            ], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function getActiveRelationships(AnnouncementsModel $record): array
    {
        $relationships = [];
        if (! $record->isDraft()) {
            $relationships[] = [
                'name' => 'status',
                'count' => 1,
                'label' => 'Announcement Status',
                'message' => 'Only draft announcements can be deleted. This announcement has status: '.$record->status,
            ];
        }

        return $relationships;
    }
}
