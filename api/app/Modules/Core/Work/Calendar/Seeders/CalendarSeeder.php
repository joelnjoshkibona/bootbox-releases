<?php

namespace App\Modules\Core\Work\Calendar\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** Calendar.list opens the page (every main role holds it); each module's records still need its own .list. */
class CalendarSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('Calendar', ['list']);
    }
}
