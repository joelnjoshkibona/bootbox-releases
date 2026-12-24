<?php

namespace App\Modules\Core\Offline\Sync\Services;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Str;

/**
 * The modules a phone may sync: an enabled module whose module.json has "sync":
 *
 *     "sync": { "keep": { "days": 90 } }      keep is optional; without it, all the user may see is kept
 *     "sync": { "reference": ["Locations"] }  reference data: what its records point at, kept on the phone read-only
 *
 * Each entry gives its model and its Create, Edit and Delete services, found by the module's naming.
 * Tests may add their own entries with fake().
 */
class SyncModules
{
    /** @var array<string, array>|null */
    private static ?array $fakes = null;

    /** @return array<string, array{key: string, model: class-string, create: class-string, edit: class-string, delete: class-string, keep: array, reference?: list<string>, form_context?: array<string, string|null>}> */
    public function all(): array
    {
        if (self::$fakes !== null) {
            return self::$fakes;
        }
        $out = [];
        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (! isset($module['manifest']['sync'])) {
                continue;
            }
            $ns = $module['namespace'];
            $out[$key] = [
                'key' => $key,
                'model' => "{$ns}\\{$key}Model",
                'create' => "{$ns}\\Services\\{$key}CreateService",
                'edit' => "{$ns}\\Services\\{$key}EditService",
                'delete' => "{$ns}\\Services\\{$key}DeleteService",
                'keep' => (array) ($module['manifest']['sync']['keep'] ?? []),
                'reference' => array_values((array) ($module['manifest']['sync']['reference'] ?? [])),
                // the fields a form opened with settings may fix: a queued create carries them, checked on push
                'form_context' => (array) ($module['manifest']['form_context'] ?? []),
            ];
        }

        return $out;
    }

    /**
     * the modules sync modules point at, kept on the phone read-only: each with its model and the sync modules
     * that name it (whose list permission lets a user have it). A sync module is never one of them.
     *
     * @return array<string, array{key: string, model: class-string, for: list<string>}>
     */
    public function references(): array
    {
        $sync = $this->all();
        $enabled = ModuleRegistry::enabled();
        $out = [];
        foreach ($sync as $key => $module) {
            foreach ($module['reference'] ?? [] as $entry) {
                // a module's name, or { "module": "Products", "columns": ["price"] } when the phone needs more of it than a
                // picker shows (a document's item catalog needs its price)
                $ref = Str::studly((string) (is_array($entry) ? ($entry['module'] ?? '') : $entry));
                if ($ref === '' || isset($sync[$ref]) || ! isset($enabled[$ref])) {
                    continue;
                }
                $out[$ref] ??= ['key' => $ref, 'model' => "{$enabled[$ref]['namespace']}\\{$ref}Model", 'for' => [], 'columns' => []];
                $out[$ref]['for'][] = $key;
                $out[$ref]['columns'] = array_values(array_unique([...$out[$ref]['columns'], ...(is_array($entry) ? (array) ($entry['columns'] ?? []) : [])]));
            }
        }

        return $out;
    }

    public function get(string $key): ?array
    {
        return $this->all()[Str::studly($key)] ?? null;
    }

    /** @param  array<string, array>|null  $modules  null puts the real ones back */
    public static function fake(?array $modules): void
    {
        self::$fakes = $modules;
    }
}
