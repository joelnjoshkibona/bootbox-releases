<?php

namespace App\Modules\Core\Messages\Announcements\Seeders;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class AnnouncementsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/AnnouncementsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Announcements');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            AnnouncementsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (AnnouncementsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    AnnouncementsModel::create($record);
                }
            });
        }
    }
}
