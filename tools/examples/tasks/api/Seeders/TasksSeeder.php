<?php

namespace App\Modules\Custom\Work\Tasks\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** The module's permissions (Tasks.list, .view, .create, .edit, .delete, .bulkAction). Add extra actions here. */
class TasksSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('Tasks');
    }
}
