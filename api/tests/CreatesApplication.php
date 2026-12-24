<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

/**
 * Builds the app for tests. Laravel's parallel runner also boots the app through this trait in
 * the parent process before any worker starts, so the SQLite files must be prepared here, not
 * only in TestCase: UsersModel reads the users table while the app boots.
 */
trait CreatesApplication
{
    public function createApplication(): Application
    {
        $this->useParallelDatabases();

        if ((getenv('DB_DRIVER') ?: ($_ENV['DB_DRIVER'] ?? null)) === 'sqlite') {
            foreach ([getenv('DB_DATABASE'), getenv('LOGS_DB_DATABASE')] as $file) {
                if ($file && $file !== ':memory:' && ! file_exists(__DIR__.'/../'.$file)) {
                    touch(__DIR__.'/../'.$file);
                }
            }
        }

        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /**
     * Under `pest --parallel` every worker process gets its own copy of both SQLite files
     * (suffixed with paratest's TEST_TOKEN), so processes never share a database. RefreshDatabase's
     * "migrated once" state is static, hence already per process. Sequential runs are untouched.
     */
    private function useParallelDatabases(): void
    {
        $token = getenv('TEST_TOKEN') ?: ($_SERVER['TEST_TOKEN'] ?? null);

        if (getenv('DB_DRIVER') === 'mysql') {
            $this->useMysqlDatabases($token ? (string) $token : null);

            return;
        }
        if (! $token || getenv('DB_DRIVER') !== 'sqlite') {
            return;
        }

        foreach (['DB_DATABASE', 'LOGS_DB_DATABASE'] as $key) {
            $file = getenv($key);

            if (! $file || $file === ':memory:' || str_ends_with($file, "_{$token}.sqlite")) {
                continue;
            }

            $file = preg_replace('/\.sqlite$/', "_{$token}.sqlite", $file);
            putenv("{$key}={$file}");
            $_ENV[$key] = $_SERVER[$key] = $file;
        }
    }

    /**
     * On MySQL (phpunit.mysql.xml) both databases are created when missing; under --parallel each process uses its own
     * `<database>_<token>`.
     */
    private function useMysqlDatabases(?string $token): void
    {
        foreach (['DB' => 'DB_DATABASE', 'LOGS_DB' => 'LOGS_DB_DATABASE'] as $prefix => $key) {
            $name = (string) getenv($key);
            if ($name === '') {
                continue;
            }
            if ($token !== null && ! str_ends_with($name, "_{$token}")) {
                $name .= "_{$token}";
            }
            $pdo = new \PDO(sprintf('mysql:host=%s;port=%s', getenv("{$prefix}_HOST") ?: '127.0.0.1', getenv("{$prefix}_PORT") ?: '3306'),
                (string) getenv("{$prefix}_USERNAME"), (string) getenv("{$prefix}_PASSWORD"));
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            putenv("{$key}={$name}");
            $_ENV[$key] = $_SERVER[$key] = $name;
        }
    }
}
