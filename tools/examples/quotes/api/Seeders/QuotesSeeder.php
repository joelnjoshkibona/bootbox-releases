<?php

namespace App\Modules\Custom\Work\Quotes\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** The module's permissions (Quotes.list, .view, .create, .edit, .delete, .bulkAction). Add extra actions here. */
class QuotesSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('Quotes');
    }
}
