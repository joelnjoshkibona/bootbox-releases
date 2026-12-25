<?php

namespace Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use RefreshDatabase;

    protected $seed = true;

    /**
     * Roll back both connections after each test, not just the default one
     * — RequestLoggingMiddleware writes to the logs connection on every
     * request, and leaving it out of the transaction would let log rows
     * accumulate across tests in the same run.
     */
    /**
     * The two connections follow DB_DRIVER ("main_sqlite"/"logs_sqlite" in the default phpunit.xml,
     * "main_mysql"/"logs_mysql" for a full-fidelity MySQL run).
     */
    protected function connectionsToTransact()
    {
        $driver = env('DB_DRIVER', 'mysql');

        return ['main_'.$driver, 'logs_'.$driver];
    }

    /**
     * This app splits its schema across two MySQL connections: "main_{driver}"
     * (business tables) and "logs_{driver}" (request/activity/error logs +
     * the queue manager tables — see app/Platform/config.php and
     * ApplicationServiceProvider::registerModules()). Migrations for the
     * logs connection live under each module's Migrations/Logs subfolder,
     * which the standard loadMigrationsFrom() glob does not discover, so
     * plain "migrate:fresh" only ever provisions the main connection.
     *
     * The app already ships the correct dual-connection procedure as the
     * "db:migrate" artisan command (App\Platform\Console\MigrateMultipleCommand).
     * RequestLoggingMiddleware runs on every API request and writes to the
     * logs connection, so tests need both connections migrated. Reuse that
     * exact command here instead of Laravel's default migrate:fresh.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // a module's own tests run only while it is switched on: a product that leaves a feature out still passes
        if (preg_match('/^App\\\\Modules\\\\(?:Kernel|Core|Custom)\\\\\w+\\\\(\w+)\\\\Tests\\\\/', static::class, $m)) {
            $this->needsModule($m[1]);
        }

        // work inside the seeded organization, as a signed-in user's request does, so
        // fixtures created outside a request get its organization_id.
        CurrentOrganization::instance()->set(Organizations::query()->orderBy('id')->first());
    }

    /**
     * A module's model by its key (Requests → its RequestsModel), so a test of a lower tier makes another module's
     * rows without importing it.
     *
     * @return class-string<Model>
     */
    protected function modelOf(string $key): string
    {
        return ModuleRegistry::all()[$key]['namespace']."\\{$key}Model";
    }

    /** Skips this test unless the module is switched on (a test of another module that leans on it says so). */
    protected function needsModule(string $key): void
    {
        if (isset(ModuleRegistry::all()[$key]) && ! ModuleRegistry::isEnabled($key)) {
            $this->markTestSkipped("{$key} is switched off");
        }
    }

    /**
     * A request that carries a bearer token signs in whoever the token names, as every real request does: a server
     * builds a new application per request (PHP-FPM; Bootbox runs no Octane), but a test keeps one application across
     * its requests, and the sanctum guard keeps the first user it resolved. Without this, the second user's request
     * in a test runs as the first user and passes their permission checks. Only a new token forgets: a test that
     * signs in with Sanctum::actingAs() (with no token, or with the one it already sent) keeps that user.
     */
    private ?string $lastAuthorization = null;

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $authorization = $server['HTTP_AUTHORIZATION'] ?? null;
        if ($authorization !== null && $authorization !== $this->lastAuthorization) {
            $this->app['auth']->forgetGuards();
        }
        $this->lastAuthorization = $authorization ?? $this->lastAuthorization;

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * A table only this test uses, gone after it. On SQLite it is made inside the test's transaction and rolled back
     * with it. On MySQL a CREATE TABLE commits the open transaction: what the test wrote after it would stay, and a
     * service's rollback to its savepoint would fail ("SAVEPOINT trans2 does not exist"). So there the test's
     * transaction is ended, the table made, a new transaction begun, and the table dropped once the test's transaction
     * is rolled back. Make it before the test writes anything: on MySQL what was written before is rolled back.
     */
    protected function createTestTable(string $table, \Closure $columns): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            Schema::create($table, $columns);

            return;
        }
        $level = $db->transactionLevel();
        while ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        Schema::dropIfExists($table); // left by a run that stopped halfway
        Schema::create($table, $columns);
        for ($i = 0; $i < $level; $i++) {
            $db->beginTransaction();
        }
        // registered after RefreshDatabase's rollback, so it runs after it: a DROP waits for the transaction's lock
        $this->beforeApplicationDestroyed(fn () => Schema::dropIfExists($table));
    }

    /**
     * The same values, of the same types, whatever order an object's keys come in (a list keeps its order). A JSON
     * column hands its objects back in its own order on MySQL (by key length, then name), and JSON says an object's
     * keys have no order, so an answer read back from one is the same answer.
     */
    protected function assertSameIgnoringKeyOrder(mixed $expected, mixed $actual, string $message = ''): void
    {
        $sorted = function (mixed $value) use (&$sorted): mixed {
            if (! is_array($value)) {
                return $value;
            }
            $value = array_map($sorted, $value);
            array_is_list($value) || ksort($value);

            return $value;
        };
        $this->assertSame($sorted($expected), $sorted($actual), $message);
    }

    /** The seeded organization (root location) every test runs in by default. */
    protected function organizationId(): int
    {
        return (int) CurrentOrganization::instance()->id();
    }

    /**
     * Migrating and seeding both databases takes most of a worker's first test, so on SQLite it is done once: the first
     * process to need it keeps a copy of the two files, and every later process (another parallel worker, or the next
     * run) copies them instead. The copy is keyed by the code that builds it (every file under app/, database/, config/
     * and lang/, by path, size and time changed) and by the day, so any change, or a new day, builds it again. A lock
     * makes parallel workers wait for the first one rather than all building at once. MySQL runs migrate as before.
     */
    protected function migrateDatabases()
    {
        $files = $this->sqliteFiles();
        if ($files === null) {
            $this->artisan('db:migrate', ['--fresh' => true, '--seed' => true]);

            return;
        }

        $dir = storage_path('framework/testing/databases');
        // parallel processes may make it at the same moment: only a folder still missing afterwards is an error
        is_dir($dir) || @mkdir($dir, 0777, true) || is_dir($dir) || throw new \RuntimeException("Cannot make {$dir}");
        $key = $this->preparedKey();
        $lock = fopen("{$dir}/prepare.lock", 'c');
        flock($lock, LOCK_EX);
        try {
            $kept = array_map(fn (string $name) => "{$dir}/{$key}-{$name}.sqlite", array_keys($files));
            if (count(array_filter($kept, 'is_file')) === count($kept)) {
                $this->closeConnections();
                foreach (array_values($files) as $i => $file) {
                    copy($kept[$i], $file);
                }

                return;
            }

            $this->artisan('db:migrate', ['--fresh' => true, '--seed' => true]);
            $this->closeConnections(); // written out in full before the copy
            foreach (glob("{$dir}/*.sqlite") ?: [] as $old) {
                unlink($old);
            }
            foreach (array_values($files) as $i => $file) {
                copy($file, "{$kept[$i]}.tmp");
                rename("{$kept[$i]}.tmp", $kept[$i]);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<string, string>|null the two SQLite files by name (main, logs), or null on MySQL or in memory */
    private function sqliteFiles(): ?array
    {
        if (env('DB_DRIVER') !== 'sqlite') {
            return null;
        }
        $files = [];
        foreach (['main', 'logs'] as $name) {
            $file = (string) config("database.connections.{$name}_sqlite.database");
            if ($file === '' || $file === ':memory:') {
                return null;
            }
            $files[$name] = str_starts_with($file, '/') ? $file : base_path($file);
        }

        return $files;
    }

    private function preparedKey(): string
    {
        $parts = [date('Y-m-d'), json_encode(config('modules.switches'))]; // a switched-off module seeds nothing
        foreach (['app', 'database', 'config', 'lang'] as $top) {
            if (! is_dir(base_path($top))) {
                continue;
            }
            $all = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($top), \FilesystemIterator::SKIP_DOTS));
            foreach ($all as $f) {
                if (! str_contains($f->getFilename(), '.sqlite')) { // the test databases themselves, and parallel runs' copies
                    $parts[] = $f->getPathname().':'.$f->getSize().':'.$f->getMTime();
                }
            }
        }
        sort($parts);

        return substr(md5(implode("\n", $parts)), 0, 16);
    }

    private function closeConnections(): void
    {
        foreach (array_keys(DB::getConnections()) as $name) {
            DB::purge($name);
        }
    }
}
