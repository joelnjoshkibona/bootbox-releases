<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Seeders;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class NotificationActionsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/NotificationActionsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('NotificationActions');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            NotificationActionsModel::withoutEvents(function () {
                // matched by its key, never its id: a product's own action may already sit at an id Bootbox later uses
                foreach ($this->jsonData['data'] as $record) {
                    if (NotificationActionsModel::query()->where('action_key', $record['action_key'])->exists()) {
                        continue;
                    }
                    unset($record['id']);
                    NotificationActionsModel::create($record);
                }
            });
        }
    }
}
