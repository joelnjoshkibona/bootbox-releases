<?php

namespace App\Modules\Kernel\Access\Roles\Seeders;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class RolesSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/RolesSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
        MainRoles::ensure();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Roles');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            RolesModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (RolesModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    RolesModel::create($record);
                }
            });
        }
    }
}
