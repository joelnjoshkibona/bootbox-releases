<?php

namespace App\Modules\Core\Approvals\RequestTypes\Seeders;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class RequestTypesSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/RequestTypesSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();

        // Every organization that exists gets a workflow for each approval-gated action (idempotent).
        RequestTypesCatalog::ensureEverywhere();
    }

    protected function permissions(): void
    {
        // Base CRUD permissions ({module}.list/.view/.create/.edit/.delete/
        // .bulkAction) are always auto-derived here -- do NOT also list them
        // in RequestTypesSeederData.json's `permissions` array, that file
        // is for EXTRAS only (import, custom actions, deleteCheck, anything
        // this call doesn't cover).
        Helpers::saveModuleCRUDPermissions('RequestTypes');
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
            RequestTypesModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (RequestTypesModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    RequestTypesModel::create($record);
                }
            });
        }
    }
}
