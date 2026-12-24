<?php

namespace App\Modules\Core\Places\Wards\Seeders;

use App\Modules\Core\Places\Wards\WardsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class WardsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/WardsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Wards');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            // ~4k rows in this dataset — a per-row exists() + create() loop is
            // ~8k individual round trips (and implicit per-statement commits),
            // which took 30+ seconds on every fresh migrate. One bulk
            // existence check + a single transaction for the creates cuts
            // that down to a handful of queries, with identical behavior
            // (still WardsModel::create() per row, so timestamps/uuid
            // default/casts all populate exactly as before).
            $existingIds = WardsModel::query()
                ->whereIn('id', array_column($this->jsonData['data'], 'id'))
                ->pluck('id')
                ->flip();

            WardsModel::withoutEvents(function () use ($existingIds) {
                DB::transaction(function () use ($existingIds) {
                    foreach ($this->jsonData['data'] as $record) {
                        if (isset($existingIds[$record['id']])) {
                            continue;
                        }
                        WardsModel::create($record);
                    }
                });
            });
        }
    }
}
