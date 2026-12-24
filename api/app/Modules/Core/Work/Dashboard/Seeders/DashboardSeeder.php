<?php

namespace App\Modules\Core\Work\Dashboard\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class DashboardSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/DashboardSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        //        Helpers::saveModuleCRUDPermissions('Dashboard');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void {}
}
