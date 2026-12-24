<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\ReportViewsModel;
use App\Platform\Services\BaseService;

/** Deletes one of the user's own saved views of a report. params: `view` (ReportViewsModel). */
final class ReportViewsDeleteService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        /** @var ReportViewsModel $view */
        $view = $params['view'];
        $view->delete();

        return $this->ok(null, 'View deleted');
    }
}
