<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Modules\Kernel\System\Trash\Contracts\KeepsAside;
use App\Modules\Kernel\System\Trash\TrashKeptModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\ModuleResolver;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The modules whose deleted records the trash holds: those whose model soft-deletes (nothing to declare), and those
 * that keep their records aside (`"trash": { "keeps": "aside" }` in module.json), whose model the trash reads through
 * TrashKeptModel.
 */
class TrashModuleResolver
{
    /** @return list<array{key: string, label: string}> */
    public static function getModules(): array
    {
        $aside = array_map(fn (string $key) => ['key' => $key, 'label' => Str::headline($key)], array_keys(self::aside()));

        return [...ModuleResolver::getTrashableModules(), ...$aside];
    }

    /**
     * The class the trash reads a module's deleted records with: its own model when that soft-deletes, TrashKeptModel
     * when its records are kept aside, null when it has no trash.
     */
    public static function resolve(string $module): ?string
    {
        if (isset(self::aside()[self::key($module)])) {
            return TrashKeptModel::class;
        }
        $modelClass = ModuleResolver::resolve($module);

        return $modelClass && ModuleResolver::usesSoftDeletes($modelClass) ? $modelClass : null;
    }

    /** The module's own model, whichever way its records are kept. */
    public static function own(string $module): ?string
    {
        return self::aside()[self::key($module)]['class'] ?? ModuleResolver::resolve($module);
    }

    public static function usesSoftDeletes(string $modelClass): bool
    {
        return ModuleResolver::usesSoftDeletes($modelClass);
    }

    /**
     * The modules that keep their deleted records aside, as declared, checked: a declaration that cannot hold fails
     * loudly.
     *
     * @return array<string, array{class: class-string, with: array<string, string>, keeper: ?class-string<KeepsAside>}>
     */
    public static function aside(): array
    {
        $out = [];
        foreach (ModuleRegistry::enabled() as $key => $module) {
            $trash = $module['manifest']['trash'] ?? null;
            if (! is_array($trash) || ! array_key_exists('keeps', $trash)) {
                continue;
            }
            $class = $module['namespace'].'\\'.$key.'Model';
            $with = $trash['with'] ?? [];
            $keeper = $trash['keeper'] ?? null;
            $wrong = match (true) {
                $trash['keeps'] !== 'aside' => 'trash.keeps is "aside" or left out, not '.json_encode($trash['keeps']),
                ! class_exists($class) => "it has no model {$class}",
                ModuleResolver::usesSoftDeletes($class) => "{$class} soft-deletes: its records are in the trash already, so trash.keeps is left out",
                ! is_array($with) => 'trash.with is { "<table>": "<column that points at the record>" }',
                $keeper !== null && ! is_subclass_of($keeper, KeepsAside::class) => "trash.keeper {$keeper} does not implement ".KeepsAside::class,
                default => null,
            };
            if ($wrong !== null) {
                throw new \LogicException("{$key}'s module.json: {$wrong}");
            }
            $out[$key] = ['class' => $class, 'with' => $with, 'keeper' => $keeper];
        }

        return $out;
    }

    /** trash.with names tables and columns that exist (asked when the tables are there: a test, not every request). */
    public static function missing(): array
    {
        $missing = [];
        foreach (self::aside() as $key => $declared) {
            foreach ($declared['with'] as $table => $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $missing[] = "{$key}: trash.with names {$table}.{$column}, which does not exist";
                }
            }
        }

        return $missing;
    }

    private static function key(string $module): string
    {
        return Str::studly(str_replace('-', '_', $module));
    }
}
