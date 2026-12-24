<?php

namespace App\Modules\Core\Phone\PhoneReleases\Seeders;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class PhoneReleasesSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/PhoneReleasesSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('PhoneReleases');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            PhoneReleasesModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (PhoneReleasesModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    PhoneReleasesModel::create($record);
                }
            });
        }
    }
}
