<?php

namespace App\Modules\Kernel\Places\LocationTypes\Seeders;

use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class LocationTypesSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/LocationTypesSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('LocationTypes');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            LocationTypesModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (LocationTypesModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    LocationTypesModel::create($record);
                }
            });
        }
    }
}
