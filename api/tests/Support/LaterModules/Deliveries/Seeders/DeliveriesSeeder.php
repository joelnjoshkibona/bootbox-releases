<?php

namespace Tests\Support\LaterModules\Deliveries\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** The seeder of a module added to a running product, as a generated module's seeder saves its permissions. */
class DeliveriesSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('Deliveries');
    }
}
