<?php

namespace App\Modules\Kernel\Content\Media\Seeders;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class MediaSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/MediaSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Media');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            MediaModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (MediaModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    MediaModel::create($record);
                }
            });
        }
    }
}
