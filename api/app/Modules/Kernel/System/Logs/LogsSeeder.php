<?php

namespace App\Modules\Kernel\System\Logs;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

class LogsSeeder extends Seeder
{
    /**
     * Run the seeder
     */
    public function run(): void
    {
        $this->permissions();
        $this->data();
    }

    /**
     * Seed module permissions
     */
    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Logs');
    }

    /**
     * Seed module data from JSON file
     */
    protected function data(): void
    {
        //        $jsonPath = __DIR__ . '/[ModuleName]SeederData.json';
        //        if (File::exists($jsonPath)) {
        //            $data = json_decode(File::get($jsonPath), true);
        //            [ModuleName]Model::insert($data);
        //        }
    }
}
