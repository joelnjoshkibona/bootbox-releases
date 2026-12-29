<?php

namespace App\Modules\Kernel\System\Settings\Seeders;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Helpers;
use App\Platform\Support\Languages;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class SettingsSeeder extends Seeder
{
    private array $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/SettingsSeederData.json';

        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        // Registers: Settings.list, Settings.create, Settings.view, Settings.edit, Settings.delete
        Helpers::saveModuleCRUDPermissions('Settings');
    }

    protected function seedData(): void
    {
        if (! isset($this->jsonData['data'])) {
            return;
        }

        SettingsModel::withoutEvents(function () {
            foreach ($this->jsonData['data'] as $record) {
                // Skip if already seeded (idempotent by key)
                if (SettingsModel::query()->where('key', $record['key'])->exists()) {
                    continue;
                }

                unset($record['id']); // Let DB auto-assign IDs
                if ($record['key'] === 'language') { // the product's main language, which need not be English
                    $record['value'] = $record['default_value'] = Languages::main();
                }

                // Eloquent casts 'options' as array, so pass it as-is (JSON decoded from file)
                SettingsModel::create($record);
            }
        });

        // Warm the cache immediately so the first getSetting() call is instant
        SettingsModel::bustCache();
    }
}
