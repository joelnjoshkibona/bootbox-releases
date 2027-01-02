<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Generated modules on the API scaffolder: with --generated every body region sits between named slot markers, balanced and each
 * named once per file; without it the files are the same less the marker lines, so a user who scaffolds by hand
 * never sees one.
 */
class ScaffolderSlotsTest extends TestCase
{
    private const MARKER = '/^[ \t]*\/\/ @generated:([a-z][a-z-]*) (begin|end)$/';

    private string $dir;

    private string $tempApp;

    private string $realApp;

    /** The scaffolder writes into a temporary app folder, so tests running beside this one never see a half-made module. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->realApp = app_path();
        $this->tempApp = sys_get_temp_dir().'/bootbox-scaffold-'.uniqid();
        File::ensureDirectoryExists($this->tempApp.'/Modules/Custom');
        $this->app->useAppPath($this->tempApp);
        $this->dir = app_path('Modules/Custom/SlotProbe/SlotProbes');
    }

    protected function tearDown(): void
    {
        $this->app->useAppPath($this->realApp);
        File::deleteDirectory($this->tempApp);
        parent::tearDown();
    }

    /** @return array<string, string> the module's files by path, the migration's date taken out */
    private function scaffold(string $scope, bool $generated): array
    {
        $this->assertSame(0, Artisan::call('bootbox:module', ['name' => 'SlotProbes', '--group' => 'SlotProbe', '--scope' => $scope, '--sync' => true, '--generated' => $generated, '--force' => true]));
        $files = [];
        foreach (File::allFiles($this->dir) as $file) {
            $files[preg_replace('/\d{4}_\d{2}_\d{2}_\d{6}_/', 'DATE_', $file->getRelativePathname())] = $file->getContents();
        }
        ksort($files);

        return $files;
    }

    /** A module made again keeps its migration's file name: under another name, a database that ran it would run it twice. */
    public function test_a_given_date_names_the_migration_and_a_wrong_one_changes_nothing(): void
    {
        $make = fn (string $date) => Artisan::call('bootbox:module', ['name' => 'SlotProbes', '--group' => 'SlotProbe', '--force' => true, '--date' => $date]);
        $migrations = fn () => array_map('basename', File::glob($this->dir.'/Migrations/*.php'));

        $this->assertSame(0, $make('2024_02_29_235959'));
        $this->assertSame(['2024_02_29_235959_create_slot_probes_table.php'], $migrations());
        foreach (['2023_02_29_000000', '2024_02_29_240000', '2024-02-29', '../x'] as $wrong) {
            $this->assertSame(1, $make($wrong), $wrong);
            $this->assertSame(['2024_02_29_235959_create_slot_probes_table.php'], $migrations(), $wrong);
        }
    }

    public static function scopes(): array
    {
        return ['organization' => ['organization'], 'location' => ['location'], 'global' => ['global']];
    }

    #[DataProvider('scopes')]
    public function test_slots_are_balanced_named_once_and_the_only_difference(string $scope): void
    {
        $plain = $this->scaffold($scope, false);
        $marked = $this->scaffold($scope, true);

        $this->assertSame(array_keys($plain), array_keys($marked));
        foreach ($plain as $path => $text) {
            $this->assertStringNotContainsString('@generated:', $text, "{$path} has a marker without --generated");
        }

        foreach ($marked as $path => $text) {
            $open = [];
            $seen = [];
            $rest = [];
            foreach (explode("\n", $text) as $line) {
                if (! preg_match(self::MARKER, $line, $m)) {
                    $rest[] = $line;

                    continue;
                }
                [, $slot, $edge] = $m;
                if ($edge === 'begin') {
                    $this->assertNotContains($slot, $seen, "{$path}: {$slot} twice");
                    $this->assertSame([], $open, "{$path}: {$slot} opens inside another slot");
                    $seen[] = $open[] = $slot;
                } else {
                    $this->assertSame($slot, array_pop($open), "{$path}: {$slot} closes what it did not open");
                }
            }
            $this->assertSame([], $open, "{$path}: unclosed slot");
            $this->assertSame($plain[$path], implode("\n", $rest), "{$path} differs by more than its markers");
        }
    }

    public function test_import_declares_the_label_column_and_on_a_location_module_the_location(): void
    {
        foreach (['organization' => ['name'], 'location' => ['name', 'location_id']] as $scope => $keys) {
            $this->assertSame(0, Artisan::call('bootbox:module', ['name' => 'SlotProbes', '--group' => 'SlotProbe', '--scope' => $scope, '--import' => true, '--force' => true]));
            $manifest = json_decode(File::get($this->dir.'/module.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($keys, array_column($manifest['import']['fields'], 'key'));
            $this->assertSame(['name'], $manifest['import']['match']);
            $this->assertSame($scope === 'location' ? ['location_id' => ['module' => 'Locations', 'label' => 'name']] : null, $manifest['references'] ?? null);
        }
        $this->assertSame(0, Artisan::call('bootbox:module', ['name' => 'SlotProbes', '--group' => 'SlotProbe', '--force' => true]));
        $this->assertArrayNotHasKey('import', json_decode(File::get($this->dir.'/module.json'), true));
    }

    public function test_the_british_spelling_of_the_scope_still_scaffolds_the_same_module(): void
    {
        // older definitions and generators pass the scope spelled the British way
        $this->assertSame($this->scaffold('organization', true), $this->scaffold('organis'.'ation', true));
    }

    public function test_the_slots_are_the_ones_p123_lists(): void
    {
        $files = $this->scaffold('organization', true);
        $slots = fn (string $path) => preg_match_all('/@generated:([a-z-]+) begin/', $files[$path], $m) ? $m[1] : [];

        $this->assertSame(['traits', 'constants', 'casts', 'relations'], $slots('SlotProbesModel.php'));
        $this->assertSame(['definition'], $slots('SlotProbesFactory.php'));
        $this->assertSame(['columns'], $slots('Migrations/DATE_create_slot_probes_table.php'));
        $this->assertSame(['permissions'], $slots('Seeders/SlotProbesSeeder.php'));
        $this->assertSame(['actions'], $slots('Routes/api.php'));
        $this->assertSame(['actions'], $slots('SlotProbesController.php'));
        $this->assertSame(['filterable', 'sortable', 'searchable', 'eager', 'bulk-actions', 'filter-fields'], $slots('Services/SlotProbesListService.php'));
        $this->assertSame(['rules'], $slots('Services/SlotProbesCreateService.php'));
        $this->assertSame(['rules'], $slots('Services/SlotProbesEditService.php'));
        $this->assertSame(['with'], $slots('Services/SlotProbesViewService.php'));
        $this->assertSame(['relationships'], $slots('Services/SlotProbesDeleteCheckService.php'));
        $this->assertSame(['csv-columns'], $slots('Services/SlotProbesCsv.php')); // the list's CSV (contract 4)
        $this->assertSame(['fields', 'cases', 'related'], $slots('Tests/SlotProbesTest.php')); // the new record's rules (contract 20), other organizations' records refused (contract 21)
        $this->assertSame(['fields'], $slots('Tests/SlotProbesSyncTest.php')); // a sync module's (contract 3)
    }

    /** --catch-up: a module made before contract 4 gets its CSV and export route exactly as a new one has them, and nothing else changes. */
    public function test_catch_up_brings_an_older_module_to_the_skeleton_of_today(): void
    {
        $fresh = $this->scaffold('location', true);
        // as a module made at contract 3: no CSV, no export route
        File::delete("{$this->dir}/Services/SlotProbesCsv.php");
        $routes = "{$this->dir}/Routes/api.php";
        File::put($routes, (string) preg_replace(['/^.*\/list\/export.*\n/m', '/^use .*(SlotProbesCsv|ListExportController);\n/m'], '', File::get($routes)));
        File::append("{$this->dir}/Services/SlotProbesListService.php", "// a user's line\n");

        $this->assertSame(0, Artisan::call('bootbox:module', ['name' => 'SlotProbes', '--group' => 'SlotProbe', '--scope' => 'location', '--catch-up' => true]));
        $this->assertStringContainsString('caught up: Services/SlotProbesCsv.php, Routes/api.php: the export route', Artisan::output());
        $this->assertSame($fresh['Services/SlotProbesCsv.php'], File::get("{$this->dir}/Services/SlotProbesCsv.php"));
        $this->assertSame($fresh['Routes/api.php'], File::get($routes));
        $this->assertStringEndsWith("// a user's line\n", File::get("{$this->dir}/Services/SlotProbesListService.php"));

        $this->assertSame(0, Artisan::call('bootbox:module', ['name' => 'SlotProbes', '--group' => 'SlotProbe', '--scope' => 'location', '--catch-up' => true]));
        $this->assertStringContainsString('SlotProbes is up to date.', Artisan::output());
    }
}
