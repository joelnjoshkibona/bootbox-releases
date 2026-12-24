<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Seeders;

use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class NotificationSubscriptionsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/NotificationSubscriptionsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('NotificationSubscriptions');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            NotificationSubscriptionsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (NotificationSubscriptionsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    NotificationSubscriptionsModel::create($record);
                }
            });
        }
    }
}
