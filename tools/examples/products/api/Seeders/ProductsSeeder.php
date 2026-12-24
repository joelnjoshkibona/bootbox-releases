<?php

namespace App\Modules\Custom\Work\Products\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** The module's permissions (Products.list, .view, .create, .edit, .delete, .bulkAction). Add extra actions here. */
class ProductsSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('Products');
    }
}
