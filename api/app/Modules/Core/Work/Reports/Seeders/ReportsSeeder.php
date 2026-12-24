<?php

namespace App\Modules\Core\Work\Reports\Seeders;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class ReportsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/ReportsSeederData.json';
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
        // in ReportsSeederData.json's `permissions` array, that file
        // is for EXTRAS only (import, custom actions, deleteCheck, anything
        // this call doesn't cover).
        Helpers::saveModuleCRUDPermissions('Reports');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
        // No role grant here. SystemSeeder assigns every permission to the
        // DEVELOPER role once, after all module seeders have run -- a
        // per-module grant would just write the same thing a second time.
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            ReportsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (ReportsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    ReportsModel::create($record);
                }
            });
        }
    }
}
