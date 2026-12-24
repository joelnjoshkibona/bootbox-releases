<?php

namespace App\Local;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;

/**
 * Brings the phone's database up to this version of the app when it starts. NativePHP does that once, after unpacking an
 * install or an update, but it marks the version as unpacked first: an app closed in between (a slow first start, the
 * system freeing memory) never got its tables, and everything it keeps on the phone failed until the next update.
 */
class PendingMigrations
{
    private static bool $looked = false;

    /** Once per process, before the first request is answered. */
    public static function runOnce(): void
    {
        if (! self::$looked) {
            self::$looked = true;
            self::run();
        }
    }

    /** @return bool whether any had to be run */
    public static function run(): bool
    {
        if (! self::pending()) {
            return false;
        }
        $lock = fopen(storage_path('framework/cache/data/migrating.lock'), 'c');
        try {
            flock($lock, LOCK_EX); // two requests at once: the second finds them done
            if (self::pending()) {
                Artisan::call('migrate', ['--force' => true]);
            }
        } finally {
            fclose($lock);
        }

        return true;
    }

    private static function pending(): bool
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));

        return ! $migrator->repositoryExists() || array_diff($files, $migrator->getRepository()->getRan()) !== [];
    }
}
