<?php

namespace App\Modules\Kernel\Content\Statuses\Seeders;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class StatusesSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/StatusesSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Statuses');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            StatusesModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (StatusesModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    StatusesModel::create($record);
                }
            });
        }
    }
}
