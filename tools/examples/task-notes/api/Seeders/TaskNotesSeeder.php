<?php

namespace App\Modules\Custom\Work\TaskNotes\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** The module's permissions (TaskNotes.list, .view, .create, .edit, .delete, .bulkAction). Add extra actions here. */
class TaskNotesSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('TaskNotes');
    }
}
