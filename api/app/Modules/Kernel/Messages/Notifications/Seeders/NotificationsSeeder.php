<?php

namespace App\Modules\Kernel\Messages\Notifications\Seeders;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class NotificationsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/NotificationsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Notifications');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            NotificationsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (NotificationsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    NotificationsModel::create($record);
                }
            });
        }
    }
}
