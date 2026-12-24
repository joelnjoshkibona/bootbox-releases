<?php

namespace App\Modules\Kernel\Content\Menus\Commands;

use App\Modules\Kernel\Content\Menus\MenusModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MenusSyncCommand extends Command
{
    protected $signature = 'menus:sync';

    protected $description = 'Sync existing menus rows from MenusSeederData.json by id (unlike MenusSeeder, which only inserts rows that do not exist yet)';

    public function handle(): int
    {
        $jsonPath = base_path('app/Modules/Kernel/Content/Menus/Seeders/MenusSeederData.json');
        if (! File::exists($jsonPath)) {
            $this->error("MenusSeederData.json not found at {$jsonPath}");

            return 1;
        }

        $records = json_decode(File::get($jsonPath), true)['data'] ?? [];

        MenusModel::withoutEvents(function () use ($records) {
            foreach ($records as $record) {
                MenusModel::query()->updateOrCreate(['id' => $record['id']], $record);
            }
        });

        $this->info('Synced '.count($records).' menu row(s) from MenusSeederData.json.');

        return 0;
    }
}
