<?php

namespace App\Modules\Custom\Work\Quotes\Services;

use App\Modules\Custom\Work\Quotes\QuotesModel;
use App\Platform\Services\BaseActivityListService;

/** The record's History tab: who changed what, newest first. */
class QuotesActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return QuotesModel::class;
    }
}
