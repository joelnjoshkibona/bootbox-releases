<?php

namespace App\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * php artisan bootbox:module Tasks --group=Work [--tier=Custom] [--label="Task"] [--section=]
 *
 * Writes a complete module folder from the stubs beside this file: module.json (with its menu link),
 * the model (organization-scoped), factory, migration, seeder (its permissions), routes, a thin controller, one
 * service per operation (List, View, Create, Edit, Delete) and a feature test. The loader finds it on the next
 * request; nothing else is edited. Run the migration and the seeder, then the test:
 *
 *   php artisan migrate && php artisan db:seed && php artisan test --filter=Tasks
 */
class MakeModuleCommand extends Command
{
    protected $signature = 'bootbox:module
        {name : The module key, plural and StudlyCase (Tasks, PriceLists)}
        {--group= : The group folder inside the tier (Work, Planning, …)}
        {--tier=Custom : Kernel, Core or Custom (a product adds Custom modules)}
        {--label= : What one record is called (default: the singular of the name)}
        {--scope=organization : Who the rows belong to: organization, location or global}
        {--label-column=name : The column a record is named by: a required string, e.g. title, reference}
        {--generated : Mark the body with named slots a code generator fills; without it no marker is written}
        {--section= : The sidebar section to hang its link under (access, places, approvals, system, configuration; empty = top level)}
        {--import : A file of records may be imported: the label column (required, matched), and on a location-scoped module the location by name or code}
        {--sync : The phone app may keep it and change it offline (sync mode); --keep-days limits what a phone keeps}
        {--keep-days= : With --sync: a phone keeps the records changed in the last N days}
        {--date= : The date in the file name of the migration, as 2027_01_02_093000 (default: now); the same date makes the same file again}
        {--force : Replace an existing folder}
        {--catch-up : For a module that exists: add only the skeleton pieces a later generator contract brought, touching nothing else}';

    protected $description = 'Create a module folder that registers itself (module.json, model, migration, routes, services, tests)';

    public function handle(): int
    {
        $name = Str::studly((string) $this->argument('name'));
        $tier = Str::studly((string) $this->option('tier'));
        $group = Str::studly((string) ($this->option('group') ?: $name));
        if (! in_array($tier, ['Kernel', 'Core', 'Custom'], true)) {
            $this->error('The tier is Kernel, Core or Custom.');

            return self::FAILURE;
        }
        // the British spelling, which older definitions and generators still pass, means the same scope
        $scope = str_replace('organis', 'organiz', (string) $this->option('scope'));
        if (! in_array($scope, ['organization', 'location', 'global'], true)) {
            $this->error('The scope is organization, location or global.');

            return self::FAILURE;
        }

        // checked before --force deletes anything; 2027_02_30 is no date, though PHP would read it as March
        $date = (string) ($this->option('date') ?: now()->format('Y_m_d_His'));
        $read = \DateTimeImmutable::createFromFormat('!Y_m_d_His', $date);
        if ($read === false || $read->format('Y_m_d_His') !== $date) {
            $this->error('The date is written as 2027_01_02_093000 (year, month, day, then the time).');

            return self::FAILURE;
        }

        $dir = app_path("Modules/{$tier}/{$group}/{$name}");
        [$label, $labels] = self::labels($name, $this->option('label') ?: null);
        $table = Str::snake($name);
        $vars = [
            '{{Name}}' => $name,
            '{{Tier}}' => $tier,
            '{{Group}}' => $group,
            '{{Namespace}}' => "App\\Modules\\{$tier}\\{$group}\\{$name}",
            '{{table}}' => $table,
            '{{route}}' => Str::kebab($name),
            '{{ns}}' => Str::camel($name), // the web's locale namespace (its CSV headers)
            '{{label}}' => $label,
            '{{labels}}' => $labels,
            '{{section}}' => $this->option('section') ? '"'.$this->option('section').'"' : 'null',
            '{{date}}' => $date,
            '{{sync}}' => $this->option('sync') ? "\n  \"sync\": ".($this->option('keep-days') ? '{ "keep": { "days": '.(int) $this->option('keep-days').' } }' : '{}').',' : '',
        ];

        $labelColumn = Str::snake((string) $this->option('label-column'));
        $vars += ['{{labelColumn}}' => $labelColumn, '{{labelColumnTitle}}' => Str::ucfirst(str_replace('_', ' ', $labelColumn))];
        $vars += $this->scopeVars($scope, $vars);
        $vars['{{import}}'] = $this->option('import') ? self::importBlock($vars['{{ns}}'], $labelColumn, $scope === 'location') : '';

        // the form's words for its fields, for a request that shows what a save would change
        $words = [$labelColumn => $labelColumn, 'description' => 'description'] + ($scope === 'location' ? ['location_id' => 'location'] : []);
        $vars['{{fields}}'] = '{ '.implode(', ', array_map(fn ($column, $word) => "\"{$column}\": \"{$vars['{{ns}}']}.form.{$word}\"", array_keys($words), $words)).' }';

        if (is_dir($dir) && $this->option('catch-up')) {
            return $this->catchUp($dir, $name, $vars);
        }
        if (is_dir($dir) && ! $this->option('force')) {
            $this->error("{$dir} exists (use --force to overwrite, or --catch-up to add what a later contract brought).");

            return self::FAILURE;
        }
        if (is_dir($dir)) {
            File::deleteDirectory($dir); // --force: start the folder afresh
        }

        foreach (File::allFiles(__DIR__.'/stubs/module') as $stub) {
            if (str_contains($stub->getFilename(), 'SyncTest') && ! $this->option('sync')) {
                continue;
            }
            $relative = strtr(str_replace('.stub', '', $stub->getRelativePathname()), $vars + ['Name' => $name]);
            $target = $dir.'/'.$relative;
            File::ensureDirectoryExists(dirname($target));
            File::put($target, self::orderImports(self::slots(strtr($stub->getContents(), $vars), (bool) $this->option('generated'))));
            $this->line('  <info>created</info> '.str_replace(base_path().'/', '', $target));
        }

        $this->newLine();
        $this->info("{$name} is ready. Next: php artisan migrate && php artisan db:seed && php artisan test --filter={$name}");
        // the apps beside the api, when the product has them
        if (is_dir(base_path('../web/scripts')) && is_file(base_path('../kit.json'))) {
            $this->line('Then the web side: cd ../web && npm run make:module -- '.Str::kebab($name));
        }

        return self::SUCCESS;
    }

    /** a slot marker is a line of its own: `// @generated:<slot> begin` or `… end`. */
    public const SLOT_MARKER = '/^[ \t]*\/\/ @generated:[a-z][a-z-]* (?:begin|end)\n/m';

    /** With --generated the markers stay for a generator to fill between; without it the file has none. */
    /**
     * --catch-up: a module made before a later generator contract gets the skeleton pieces that contract added,
     * and nothing else changes. Contract 4: the list's CSV (`Services/{Module}Csv.php`) and its export route. Each piece
     * is added only when it is missing; a piece that cannot be placed is named, to be added by hand.
     */
    private function catchUp(string $dir, string $name, array $vars): int
    {
        $generated = str_contains((string) @file_get_contents("{$dir}/Services/{$name}ListService.php"), '// @generated:');
        $added = [];
        $csv = "{$dir}/Services/{$name}Csv.php";
        if (! is_file($csv)) {
            File::put($csv, self::orderImports(self::slots(strtr(File::get(__DIR__.'/stubs/module/Services/NameCsv.php.stub'), $vars), $generated)));
            $added[] = "Services/{$name}Csv.php";
        }
        $routes = "{$dir}/Routes/api.php";
        $text = is_file($routes) ? File::get($routes) : '';
        if ($text !== '' && ! str_contains($text, "/{$vars['{{route}}']}/list/export'")) {
            $stub = strtr(File::get(__DIR__.'/stubs/module/Routes/api.php.stub'), $vars);
            preg_match('/^.*\/list\/export\'.*\n/m', $stub, $line);
            $list = '/^.*Route::get\(\''.preg_quote("/{$vars['{{route}}']}/list", '/').'\'.*\n/m';
            if ($line && preg_match($list, $text)) {
                $text = (string) preg_replace($list, '$0'.str_replace('$', '\$', $line[0]), $text, 1);
                foreach (["use {$vars['{{Namespace}}']}\\Services\\{$name}Csv;", 'use App\\Platform\\Support\\Export\\ListExportController;'] as $use) {
                    if (! str_contains($text, $use)) {
                        $text = (string) preg_replace('/^use /m', $use."\nuse ", $text, 1);
                    }
                }
                File::put($routes, self::orderImports($text));
                $added[] = 'Routes/api.php: the export route';
            } else {
                $this->warn("Routes/api.php: add the export route by hand, beside the list route: {$line[0]}");
            }
        }
        $this->line($added === [] ? "{$name} is up to date." : "{$name} caught up: ".implode(', ', $added));

        return self::SUCCESS;
    }

    /**
     * A PHP file's import lines in the formatter's order (Pint's ordered_imports: case-insensitive, `\` read as a
     * space): a stub's imports depend on the module's name, so the order is known only once the name is in.
     */
    public static function orderImports(string $text): string
    {
        return (string) preg_replace_callback('/^(?:use [^;\n]+;\n)+/m', function ($m) {
            $lines = explode("\n", rtrim($m[0], "\n"));
            usort($lines, fn ($a, $b) => strcasecmp(str_replace('\\', ' ', $a), str_replace('\\', ' ', $b)));

            return implode("\n", $lines)."\n";
        }, $text, 1);
    }

    public static function slots(string $text, bool $generated): string
    {
        return $generated ? $text : (string) preg_replace(self::SLOT_MARKER, '', $text);
    }

    /**
     * The parts of the skeleton that depend on who the rows belong to: the model's scope, the columns, the
     * rules, the factory, the manifest and the isolation test.
     */
    private function scopeVars(string $scope, array $vars): array
    {
        $org = $scope !== 'global';
        $location = $scope === 'location';
        $isolation = strtr(File::get(__DIR__."/stubs/scope/isolation-{$scope}.stub"), $vars);

        return [
            '{{scope}}' => $scope,
            '{{scopeDoc}}' => match ($scope) {
                'organization' => "Scoped to the request's organization (BelongsToOrganization)",
                'location' => "Belongs to one location in the request's organization: lists and records follow the locations a user reaches",
                'global' => 'Shared reference data: every organization reads the same rows',
            },
            '{{orgTraitImport}}' => $org ? "use App\\Modules\\Kernel\\Organizations\\Organizations\\Traits\\BelongsToOrganization;\n" : '',
            '{{traits}}' => ($org ? 'BelongsToOrganization, ' : '').'HasFactory, HasVersion, SoftDeletes',
            '{{locationBearing}}' => $location ? "\n    /** Rows belong to a location: the list and every by-uuid read follow the user's reach. */\n    protected static bool \$locationBearing = true;\n" : '',
            '{{scopeColumns}}' => ($org ? "            \$table->unsignedBigInteger('organization_id')->nullable()->index(); // the root location\n" : '')
                .($location ? "            \$table->unsignedBigInteger('location_id')->index(); // the location the row belongs to\n" : ''),
            '{{uniqueColumns}}' => $org ? "['organization_id', '{$vars['{{labelColumn}}']}']" : "'{$vars['{{labelColumn}}']}'",
            '{{uniqueRule}}' => $org ? 'unique_in_org' : 'unique',
            '{{ruleImport}}' => $location ? "use App\\Platform\\Rules\\AccessibleLocation;\n" : '',
            '{{createLocationRule}}' => $location ? "            'location_id' => ['required', 'integer', 'exists_in_org:locations,id', new AccessibleLocation],\n" : '',
            '{{editLocationRule}}' => $location ? "            'location_id' => ['sometimes', 'required', 'integer', 'exists_in_org:locations,id', new AccessibleLocation],\n" : '',
            '{{factoryImport}}' => $location ? "use App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization;\n" : '',
            '{{factoryLocation}}' => $location ? "            'location_id' => CurrentOrganization::instance()->id(), // the organization's root location\n" : '',
            '{{createExtra}}' => $location ? ", 'location_id' => \$org->id" : '',
            '{{isolationTest}}' => rtrim($isolation, "\n"),
            '{{locationCase}}' => $location ? "            'no location_id' => [['location_id' => null], 'location_id'],\n" : '',
            '{{relatedTest}}' => $location ? strtr(File::get(__DIR__.'/stubs/scope/related-location.stub'), $vars) : '',
        ];
    }

    /** The manifest's import block (and, on a location-scoped module, the location reference it names a location by). */
    public static function importBlock(string $ns, string $labelColumn, bool $location): string
    {
        $fields = ['      { "key": "'.$labelColumn.'", "label": "'.$ns.'.columns.'.$labelColumn.'", "required": true }'];
        if ($location) {
            $fields[] = '      { "key": "location_id", "label": "terms.location", "required": true, "by": ["name", "code"] }';
        }

        return ($location ? "\n  \"references\": { \"location_id\": { \"module\": \"Locations\", \"label\": \"name\" } }," : '')
            ."\n  \"import\": {\n    \"fields\": [\n".implode(",\n", $fields)."\n    ],\n    \"match\": [\"{$labelColumn}\"]\n  },";
    }

    /**
     * What one record and the records are called: the --label given, or the name's in sentence case ("Unit of measure");
     * the head noun is the one made singular or plural, the word before "of" when there is one ("Units of measure"),
     * else the last ("Tax rates"). The generator engine words them the same way (ModuleSpec::recordLabels).
     *
     * @return array{0: string, 1: string}
     */
    public static function labels(string $name, ?string $label = null): array
    {
        $head = function (string $text, callable $change): string {
            $words = explode(' ', $text);
            $of = array_search('of', array_map('strtolower', $words), true);
            $i = is_int($of) && $of > 0 ? $of - 1 : count($words) - 1;
            $words[$i] = $change($words[$i]);

            return implode(' ', $words);
        };
        $one = $label ?? $head(ucfirst(strtolower(Str::headline($name))), fn (string $w) => Str::singular($w));

        return [$one, $head($one, fn (string $w) => Str::plural($w))];
    }
}
