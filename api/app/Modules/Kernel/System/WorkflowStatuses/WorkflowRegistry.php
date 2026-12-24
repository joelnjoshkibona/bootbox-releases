<?php

namespace App\Modules\Kernel\System\WorkflowStatuses;

use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Schema\Blueprint;

/**
 * The workflows, read from the manifests of the enabled modules, never listed in the core:
 *
 *   "workflows": { "task": { "name": "Tasks", "names": { "sw": "Kazi" }, "table": "task_statuses", "statuses": [
 *     { "code": "open", "label": "Open", "labels": { "sw": "Wazi" }, "tone": "info", "sort_order": 1, "is_terminal": false }, …
 *   ] } }
 *
 * `label` (and `name`) is the English; `labels` (`names`) the words in each other language the product has, by code. An
 * older declaration's `label_sw` (`name_sw`) is still read, as the Swahili.
 *
 * The statuses there are the defaults: what a new organization gets and what Reset to defaults restores. A status may say
 * `"locked": true` (default: its is_terminal): a record in it is no longer edited; like a
 * code, that is the module's, never an organization's.
 */
class WorkflowRegistry
{
    /** @var array<string, array{table: string, statuses: array<int, array<string, mixed>>, module: string, name?: ?string, names?: array<string, string>}> added by tests */
    private static array $extra = [];

    /** @return array<string, array{table: string, statuses: array<int, array<string, mixed>>, module: string}> */
    public static function all(): array
    {
        $found = [];
        foreach (ModuleRegistry::enabled() as $key => $module) {
            foreach ($module['manifest']['workflows'] ?? [] as $workflow => $def) {
                $found[$workflow] = ['table' => $def['table'], 'statuses' => $def['statuses'] ?? [], 'module' => $key, 'name' => $def['name'] ?? null, 'names' => self::others($def, 'names', 'name_sw')];
            }
        }

        return self::$extra + $found;
    }

    /**
     * A declaration's words in the other languages, by code: its `labels` (or `names`), with an older `label_sw`
     * (`name_sw`) as the Swahili. Empty words are left out.
     *
     * @return array<string, string>
     */
    public static function others(array $declared, string $key = 'labels', string $sw = 'label_sw'): array
    {
        $words = (array) ($declared[$key] ?? []);
        if (! empty($declared[$sw])) {
            $words['sw'] ??= (string) $declared[$sw];
        }

        return array_filter(array_map('strval', $words), fn (string $w) => trim($w) !== '');
    }

    /** The codes of a workflow's locked statuses: `locked`, else `is_terminal`. */
    public static function lockedCodes(string $workflow): array
    {
        $codes = [];
        foreach (self::all()[$workflow]['statuses'] ?? [] as $s) {
            if ((bool) ($s['locked'] ?? $s['is_terminal'] ?? false)) {
                $codes[] = (string) $s['code'];
            }
        }

        return $codes;
    }

    /** @return array{table: string, statuses: array<int, array<string, mixed>>, module: string} */
    public static function get(string $workflow): array
    {
        return self::all()[$workflow] ?? throw new ApplicationException("Unknown workflow '{$workflow}'", ['workflow' => ["Unknown workflow '{$workflow}'"]]);
    }

    /** A workflow declared without a manifest, for tests. */
    public static function register(string $workflow, string $table, array $statuses, string $module = 'Test'): void
    {
        self::$extra[$workflow] = ['table' => $table, 'statuses' => $statuses, 'module' => $module];
    }

    public static function forget(string $workflow): void
    {
        unset(self::$extra[$workflow]);
    }

    /** The columns every `<workflow>_statuses` table has. Use in the owning module's migration. */
    public static function columns(Blueprint $table): void
    {
        $table->id();
        $table->unsignedBigInteger('organization_id')->nullable()->index();
        $table->string('code', 60); // fixed once seeded: the only value code compares
        $table->string('label', 120); // the English
        $table->json('labels')->nullable(); // the other languages' words, by code: {"sw": "Wazi"}
        $table->string('tone', 10)->default('muted');
        $table->unsignedInteger('sort_order')->default(0);
        $table->boolean('is_terminal')->default(false);
        $table->timestamps();
        $table->unique(['organization_id', 'code']);
    }
}
