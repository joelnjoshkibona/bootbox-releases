<?php

namespace App\Modules\Custom\Work\Products\Services;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Platform\Services\BaseActivityListService;

/** The record's History tab: who changed what, newest first. */
class ProductsActivityListService extends BaseActivityListService
{
    protected function getModelClass(): string
    {
        return ProductsModel::class;
    }
}
