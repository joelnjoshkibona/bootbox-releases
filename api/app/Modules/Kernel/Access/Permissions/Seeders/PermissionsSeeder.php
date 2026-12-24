<?php

namespace App\Modules\Kernel\Access\Permissions\Seeders;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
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
        if (isset($this->jsonData['permissions'])) {
            $created = [];
            foreach ($this->jsonData['permissions'] as $record) {
                if (! PermissionsModel::query()->where('name', $record['name'])->exists()) {
                    $created[] = $record['name'];
                }
                Helpers::savePermission($record);
            }

            // a re-seed leaves the Editor / Viewer sets alone, so permissions that are new in this run
            // are added to the roles whose default set lists them.
            MainRoles::grantNewPermissions($created);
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
