<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

class AnnouncementsDownloadSkippedCsvService
{
    public function execute(array $params): array
    {
        try {
            if (empty($params['uuid'])) {
                throw new ApplicationException('UUID is required.');
            }

            $announcement = AnnouncementsModel::with('csvSkippedMedia')
                ->where('uuid', $params['uuid'])
                ->first();

            if (! $announcement) {
                throw new ApplicationException('Announcement not found.');
            }

            if (! $announcement->csvSkippedMedia) {
                throw new ApplicationException('No skipped rows file available for this announcement.');
            }

            if (! $announcement->csvSkippedMedia->fileExists()) {
                throw new ApplicationException('Skipped rows file could not be found on disk.');
            }

            return Helpers::success([
                'media' => $announcement->csvSkippedMedia,
                'filename' => 'announcement_'.$announcement->id.'_skipped_rows.csv',
            ], 'File ready for download');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }
}
