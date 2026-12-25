<?php

namespace App\Modules\Kernel\Access\Permissions\Seeders;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class PermissionsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/PermissionsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Permissions');
        // permissions new in a seed run reach the main roles in SystemSeeder, once every module has seeded its own.
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            PermissionsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (PermissionsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    PermissionsModel::create($record);
                }
            });
        }
    }
}
