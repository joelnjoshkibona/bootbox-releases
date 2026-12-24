<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

class ScheduledTasksSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('ScheduledTasks');
    }
}
