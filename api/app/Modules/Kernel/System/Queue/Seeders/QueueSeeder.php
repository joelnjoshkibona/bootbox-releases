<?php

namespace App\Modules\Kernel\System\Queue\Seeders;

use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class QueueSeeder extends Seeder
{
    private array $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/QueueSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true) ?? [];
        }

        $this->permissions();
        $this->seedJobTypes();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('QueueManager');

        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedJobTypes(): void
    {
        if (! isset($this->jsonData['job_types'])) {
            return;
        }

        QueueJobTypesModel::withoutEvents(function () {
            foreach ($this->jsonData['job_types'] as $record) {
                $key = $record['key'];
                unset($record['id']);
                QueueJobTypesModel::updateOrCreate(['key' => $key], $record);
            }
        });
    }
}
