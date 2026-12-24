<?php

namespace App\Modules\Core\Approvals\Requests\Seeders;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class RequestsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/RequestsSeederData.json';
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
        // in RequestsSeederData.json's `permissions` array, that file
        // is for EXTRAS only (import, custom actions, deleteCheck, anything
        // this call doesn't cover).
        // approvals go through the engine only (the edit, delete and bulk routes are gone), so only
        // list, view and create (sending through the approval gate) are seeded.
        Helpers::saveModuleCRUDPermissions('Requests', ['list', 'view', 'create']);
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
            RequestsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (RequestsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    RequestsModel::create($record);
                }
            });
        }
    }
}
