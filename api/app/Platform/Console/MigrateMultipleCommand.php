<?php

namespace App\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

class MigrateMultipleCommand extends Command
{
    protected $signature = 'db:migrate {--seed} {--fresh}';

    protected $description = 'Drop all tables and re-run all migrations for multiple database connections';

    public function handle()
    {
        $this->quarantineDuplicateTopLevelMigrations();

        $migrateCommand = $this->option('fresh') ? 'migrate:fresh' : 'migrate';

        $connection = 'main_'.env('DB_DRIVER', 'sqlite');

        $this->info("Processing {$connection} connection...");

        // Drop all tables for this connection if fresh is used
        // if($this->option('fresh')) Schema::connection($connection)->dropAllTables();

        // Run migrations for this connection
        $this->info("Running migrations for {$connection}...");
        Artisan::call($migrateCommand, [
            '--database' => $connection,
            '--force' => true,
        ]);

        $this->comment(Artisan::output());

        $connection = 'logs_'.env('DB_DRIVER', 'sqlite');
        $this->info("Processing {$connection} connection...");

        // Run migrations for this connection
        $this->info("Running migrations for {$connection}...");
        Artisan::call($migrateCommand, [
            '--database' => $connection,
            '--path' => 'app/Modules/Kernel/System/Logs/Migrations/Logs',
            '--force' => true,
        ]);

        $this->comment(Artisan::output());

        Artisan::call('migrate', [
            '--database' => $connection,
            '--path' => 'app/Modules/Kernel/System/Queue/Migrations/Logs',
            '--force' => true,
        ]);

        $this->comment(Artisan::output());

        // NOT $migrateCommand: migrate:fresh --path=X still wipes every table
        // on the connection (the drop step ignores --path entirely — see
        // FreshCommand::handle(), it calls db:wipe with no path filter, only
        // the later create step is path-scoped), so a second/third fresh call
        // against the same logs_* connection would destroy the tables the
        // two calls above just created. Plain migrate matches the Queue
        // block's existing pattern above for the identical reason.
        Artisan::call('migrate', [
            '--database' => $connection,
            '--path' => 'app/Modules/Kernel/System/Drafts/Migrations/Logs',
            '--force' => true,
        ]);

        $this->comment(Artisan::output());

        Artisan::call('migrate', [
            '--database' => $connection,
            '--path' => 'app/Modules/Kernel/System/ScheduledTasks/Migrations/Logs',
            '--force' => true,
        ]);

        $this->comment(Artisan::output());

        // the record of API keys' calls
        Artisan::call('migrate', [
            '--database' => $connection,
            '--path' => 'app/Modules/Core/Access/ApiKeys/Migrations/Logs',
            '--force' => true,
        ]);

        $this->comment(Artisan::output());

        $this->info('All databases have been migrated successfully!');

        if ($this->option('seed')) {
            // Seeding Database
            $this->info('Seeding database...');
            Artisan::call('db:seed', [
                '--force' => true,
            ]);

            $this->comment(Artisan::output());

            $this->info('Seeding completed successfully!');
        }
    }

    /**
     * Move any top-level database/migrations/*.php that creates the SAME table
     * as an existing module-scoped migration out to
     * database/migrations_quarantined/ before migrating.
     *
     * Migrations in this project are module-scoped
     * (app/Modules/{Group}/{Module}/Migrations/) and every registered
     * module's folder is auto-loaded ALONGSIDE Laravel's default
     * database/migrations/ path. A file present in both places creates the same
     * table twice, and the second attempt dies with "table already exists".
     *
     * How that happens in practice: the integration-fixture workflow has you
     * copy a fixture's migration into database/migrations/ so SchemaIntrospector
     * can see a real table, then run make:module -- which writes its OWN copy
     * under the module. From that point the top-level file has served its only
     * purpose, but nothing removes it, and the damage surfaces much later on the
     * next `migrate --fresh` as *unrelated* suites failing in shared setUp()
     * with nothing naming the real cause. Pure unit tests still pass, which
     * makes it read like an auth bug rather than a schema one.
     *
     * This guard lives here, rather than in make:module, precisely because the
     * failure is a MIGRATE-time one: scaffolding is only one of the ways to end
     * up in this state (copy a fixture migration and simply run the test suite
     * and you are already there), and this command is what RefreshDatabase
     * invokes, so nothing can route around it.
     *
     * Deliberately narrow: only a top-level file whose table is already owned by
     * a module migration is moved. A legitimately top-level migration for a
     * table no module owns is left completely alone. Files are MOVED, never
     * deleted, into a path Laravel does not scan -- recovering one is a single
     * mv -- and database/migrations/ itself stays in place so Laravel's default
     * path still exists.
     */
    protected function quarantineDuplicateTopLevelMigrations(): void
    {
        $source = database_path('migrations');
        if (! is_dir($source)) {
            return;
        }

        $topLevel = glob($source.'/*.php') ?: [];
        if (empty($topLevel)) {
            return;
        }

        // Tables already claimed by a module-scoped migration.
        $moduleTables = [];
        foreach ((glob(app_path('Modules/*/*/Migrations/*.php')) ?: [])
            + (glob(app_path('Modules/*/*/*/Migrations/*.php')) ?: []) as $file) {
            if (preg_match('/_create_(.+)_table\.php$/', basename($file), $m)) {
                $moduleTables[$m[1]] = $file;
            }
        }

        if (empty($moduleTables)) {
            return;
        }

        $target = database_path('migrations_quarantined');
        foreach ($topLevel as $file) {
            if (! preg_match('/_create_(.+)_table\.php$/', basename($file), $m)) {
                continue;
            }
            $table = $m[1];
            if (! isset($moduleTables[$table])) {
                continue; // no module owns this table — genuinely a top-level migration
            }

            if (! is_dir($target) && ! mkdir($target, 0755, true) && ! is_dir($target)) {
                $this->error("Could not create {$target} — leaving database/migrations/ untouched");

                return;
            }

            if (@rename($file, $target.'/'.basename($file))) {
                $this->warn(sprintf(
                    'Quarantined database/migrations/%s — "%s" is already created by %s. '
                        .'Two migrations for one table would fail this run; the file was moved, not deleted '
                        .'(database/migrations_quarantined/).',
                    basename($file),
                    $table,
                    str_replace(base_path().'/', '', $moduleTables[$table])
                ));
            } else {
                $this->error('Could not move '.basename($file).' out of database/migrations/');
            }
        }
    }
}
