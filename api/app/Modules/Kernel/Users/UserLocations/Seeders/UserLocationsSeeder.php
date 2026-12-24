<?php

namespace App\Modules\Kernel\Users\UserLocations\Seeders;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class UserLocationsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/UserLocationsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        // Base CRUD permissions ({module}.list/.view/.create/.edit/.delete/
        // .bulkAction) are always auto-derived here -- do NOT also list them
        // in UserLocationsSeederData.json's `permissions` array, that file
        // is for EXTRAS only (import, custom actions, deleteCheck, anything
        // this call doesn't cover).
        Helpers::saveModuleCRUDPermissions('UserLocations');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            UserLocationsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (UserLocationsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    UserLocationsModel::create($record);
                }
            });
        }
    }
}
