<?php

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A status's words in every language: each `<workflow>_statuses` table's `label_sw` becomes `labels`, the other
 * languages' words by code ({"sw": "Wazi"}). Every module's declared table is converted, switched on or not; a table
 * made after this already has `labels` (WorkflowRegistry::columns()).
 */
return new class extends Migration
{
    /** @var list<string>|null other tables, for a test */
    public ?array $probeTables = null;

    public function up(): void
    {
        foreach ($this->tables() as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'label_sw')) {
                continue;
            }
            if (! Schema::hasColumn($table, 'labels')) {
                Schema::table($table, fn (Blueprint $t) => $t->json('labels')->nullable()->after('label'));
            }
            DB::table($table)->whereNotNull('label_sw')->where('label_sw', '!=', '')->orderBy('id')->each(function ($row) use ($table) {
                $labels = (array) json_decode((string) ($row->labels ?? ''), true);
                $labels['sw'] ??= $row->label_sw;
                DB::table($table)->where('id', $row->id)->update(['labels' => json_encode($labels, JSON_UNESCAPED_UNICODE)]);
            });
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('label_sw'));
        }
    }

    public function down(): void
    {
        foreach ($this->tables() as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'labels') || Schema::hasColumn($table, 'label_sw')) {
                continue;
            }
            Schema::table($table, fn (Blueprint $t) => $t->string('label_sw', 120)->nullable()->after('label'));
            DB::table($table)->whereNotNull('labels')->orderBy('id')->each(function ($row) use ($table) {
                DB::table($table)->where('id', $row->id)->update(['label_sw' => json_decode((string) $row->labels, true)['sw'] ?? null]);
            });
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('labels'));
        }
    }

    /** @return list<string> */
    private function tables(): array
    {
        if ($this->probeTables !== null) {
            return $this->probeTables;
        }
        $tables = [];
        foreach (ModuleRegistry::all() as $module) {
            foreach ($module['manifest']['workflows'] ?? [] as $def) {
                $tables[] = (string) $def['table'];
            }
        }

        return array_values(array_unique($tables));
    }
};
