<?php

namespace App\Modules\Core\Work\Imports\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\Export\ExportText;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Every module's import block names what exists: its fields are columns of its table (or, with its own "create"
 * service, that service's inputs), each with words; a field that
 * names a record by `by` is a declared reference, by columns of the referred table; a choice is the module's workflow
 * or a list; its match fields are its own fields; its services and its {Module}.import permission exist.
 */
class ImportBlocksAreValidTest extends TestCase
{
    public function test_every_import_block_names_what_exists(): void
    {
        $problems = [];
        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (isset($module['manifest']['import'])) {
                $problems = [...$problems, ...self::problems($key, $module)];
            }
        }
        $this->assertSame([], $problems);
    }

    public function test_a_broken_block_is_caught(): void
    {
        $users = ['namespace' => 'App\\Modules\\Kernel\\Users\\Users', 'manifest' => [
            'references' => [],
            'import' => ['fields' => [['key' => 'nope', 'label' => 'no.such.words'], ['key' => 'name', 'label' => 'users.columns.name', 'by' => ['name']]], 'match' => ['email']],
        ]];
        $problems = self::problems('Users', $users);
        $this->assertContains('Users: field "nope" is not a column of users', $problems);
        $this->assertContains('Users: field "nope" has no words for no.such.words', $problems);
        $this->assertContains('Users: field "name" names a record by [name] but is not a declared reference', $problems);
        $this->assertContains('Users: match field "email" is not one of its fields', $problems);
    }

    /** @return list<string> */
    private static function problems(string $key, array $module): array
    {
        $out = [];
        $block = $module['manifest']['import'];
        $model = $module['namespace']."\\{$key}Model";
        if (! class_exists($model)) {
            return ["{$key}: no model {$model}"];
        }
        $table = (new $model)->getTable();
        $words = new ExportText('en', 'UTC');
        $references = (array) ($module['manifest']['references'] ?? []);
        $keys = [];
        foreach ((array) ($block['fields'] ?? []) as $f) {
            $k = (string) ($f['key'] ?? '');
            $keys[] = $k;
            if (! isset($block['create']) && ! Schema::hasColumn($table, $k)) { // a block's own service takes its own inputs
                $out[] = "{$key}: field \"{$k}\" is not a column of {$table}";
            }
            $label = (string) ($f['label'] ?? '');
            if ($label === '' || $words->t($label) === $label) {
                $out[] = "{$key}: field \"{$k}\" has no words for {$label}";
            }
            if (isset($f['by'])) {
                $refers = $references[$k]['module'] ?? null;
                $referred = $refers ? (ModuleRegistry::all()[$refers] ?? null) : null;
                if ($referred === null) {
                    $out[] = "{$key}: field \"{$k}\" names a record by [".implode(', ', (array) $f['by']).'] but is not a declared reference';
                } else {
                    $rm = $referred['namespace']."\\{$refers}Model";
                    foreach ((array) $f['by'] as $col) {
                        if (! Schema::hasColumn((new $rm)->getTable(), (string) $col)) {
                            $out[] = "{$key}: field \"{$k}\" names a {$refers} record by \"{$col}\", which is not one of its columns";
                        }
                    }
                }
            }
            $choices = $f['choices'] ?? null;
            if ($choices !== null && ! ($choices === 'workflow' ? defined("{$model}::WORKFLOW") : (is_array($choices) && $choices !== []) || (is_string($choices) && method_exists($choices, 'options')))) {
                $out[] = "{$key}: field \"{$k}\" has choices that are neither the module's workflow, a list, nor a class with options()";
            }
        }
        foreach ((array) ($block['match'] ?? []) as $m) {
            if (! in_array($m, $keys, true)) {
                $out[] = "{$key}: match field \"{$m}\" is not one of its fields";
            }
        }
        foreach (['create', ...(($block['match'] ?? []) ? ['edit'] : [])] as $kind) {
            $class = $block[$kind] ?? $key.ucfirst($kind).'Service';
            if (! class_exists($module['namespace']."\\Services\\{$class}")) {
                $out[] = "{$key}: no {$class} for its import";
            }
        }
        if (! PermissionsModel::query()->where('name', "{$key}.import")->exists()) {
            $out[] = "{$key}: its {$key}.import permission is not seeded";
        }

        return $out;
    }
}
