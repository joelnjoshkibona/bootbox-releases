<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Platform\Modules\ModuleDemoSeeders;
use App\Platform\Modules\SystemSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {

        $this->call([
            SystemSeeder::class,
        ]);

        // The prototype's demo organizations, users and approvals, then each module's own demo records
        // (Seeders/{Module}DemoSeeder.php), for local screens only.
        if (self::seedsDemo()) {
            $this->call([DemoSeeder::class, ModuleDemoSeeders::class]);
        }
    }

    /** never in testing or production; DEMO_SEED=false turns it off elsewhere too (a staging server running APP_ENV=local). */
    public static function seedsDemo(): bool
    {
        return config('app.demo_seed') && ! app()->environment(['testing', 'production']);
    }
}
