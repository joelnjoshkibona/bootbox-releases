<?php

namespace App\Modules\Kernel\System\Logs\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

// use App\Modules\Kernel\System\Logs\LogsModel;

class LogsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/LogsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Logs');
        // The organization's own activity page: the organization's data, unlike the platform logs above. Owner and Admin hold it via '*'.
        Helpers::saveModuleCRUDPermissions('ActivityLogs');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        // if(isset($this->jsonData['data'])) {
        //     foreach ($this->jsonData['data'] as $record) {
        //         if (LogsModel::query()->where(['id' => $record['id']])->exists()) continue;
        //         LogsModel::insert($record);
        //     }
        // }
    }
}
