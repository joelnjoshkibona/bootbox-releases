<?php

namespace App\Modules\Kernel\System\Trash\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** see the trash, restore from it, delete from it for good (Delete for good, Empty trash). */
class TrashSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Trash.list', 'See deleted records', 'See the deleted records of the modules one may list, who deleted them and the days left'],
            ['Trash.restore', 'Restore deleted records', 'Put a deleted record back, with what was deleted with it'],
            ['Trash.purge', 'Delete records for good and empty the trash', 'Delete records in the trash for good, or empty the trash'],
        ] as [$name, $title, $description]) {
            Helpers::savePermission(['name' => $name, 'title' => $title, 'description' => $description, 'module' => 'Trash']);
        }
    }
}
