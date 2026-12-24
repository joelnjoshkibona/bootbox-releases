<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Seeders;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class NotificationMappingsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/NotificationMappingsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('NotificationMappings');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            // a mapping names its action by the seed file's id; the action is found by its key, since a product's
            // database may hold it at another id. A mapping already there (its action and channel) is left as it is.
            $actions = json_decode((string) File::get(dirname(__DIR__, 2).'/NotificationActions/Seeders/NotificationActionsSeederData.json'), true)['data'] ?? [];
            $keyOf = array_column($actions, 'action_key', 'id');
            NotificationMappingsModel::withoutEvents(function () use ($keyOf) {
                foreach ($this->jsonData['data'] as $record) {
                    $actionId = isset($keyOf[$record['notification_action_id']])
                        ? NotificationActionsModel::query()->where('action_key', $keyOf[$record['notification_action_id']])->value('id')
                        : null;
                    if ($actionId === null
                        || NotificationMappingsModel::query()->where('notification_action_id', $actionId)->where('channel', $record['channel'])->exists()) {
                        continue;
                    }
                    unset($record['id']);
                    NotificationMappingsModel::create(['notification_action_id' => $actionId] + $record);
                }
            });
        }
    }
}
