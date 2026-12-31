<?php

namespace App\Modules\Core\Work\Imports;

use App\Http\Controllers\Controller;
use App\Modules\Core\Work\Imports\Services\ImportFile;
use App\Modules\Core\Work\Imports\Services\ImportResolver;
use App\Modules\Core\Work\Imports\Services\ImportTemplate;
use App\Modules\Core\Work\Imports\Services\ModuleImport;
use App\Modules\Core\Work\Imports\Services\ModuleImporter;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Actions\ActionApprovals;
use App\Platform\Actions\ActionGate;
use App\Platform\Actions\ModuleSaves;
use App\Platform\Actions\PendingBatch;
use App\Platform\Services\ImportRuns;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Languages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * A module's import, step by step: its template, the file read (headers, rows, a suggested mapping), the values
 * that do not resolve, the check (a dry run), and the start (a run, or at once with no runs). Only a module with an
 * import block has these, and only for users who hold its {Module}.import.
 */
class ImportsController extends Controller
{
    public function template(string $module)
    {
        $import = $this->import($module);
        $file = app(ImportTemplate::class)->write($import);

        return response()->download($file['path'], $file['name'])->deleteFileAfterSend();
    }

    public function read(Request $request, string $module): JsonResponse
    {
        $import = $this->import($module);
        $request->validate(['file' => ['required', 'file', 'max:'.ImportFile::MAX_KB]]);

        return $this->answer(function () use ($request, $import) {
            $file = ImportFile::keep($request->file('file'), $import->module, $this->org());

            return [
                'token' => $file->token,
                'file' => $file->name,
                'headers' => $file->headers,
                'rows' => count($file->rows),
                'fields' => array_map(fn ($f) => ['key' => $f['key'], 'label' => ModuleImport::label($f), 'required' => $f['required'], 'refers' => $f['refers'], 'choices' => $f['choices'] !== null], $import->fields),
                'match' => $import->match,
                'mapping' => $this->suggest($import, $file->headers),
            ];
        });
    }

    public function values(Request $request, string $module): JsonResponse
    {
        $import = $this->import($module);
        $plan = $this->plan($request);

        return $this->answer(function () use ($request, $import, $plan) {
            $file = ImportFile::open((string) $request->input('token'), $import->module, $this->org());
            $resolver = new ImportResolver($import, $plan['values']);
            $out = [];
            foreach ($plan['mapping'] as $header => $key) {
                $field = $key ? $import->field((string) $key) : null;
                if (! $field || ! $resolver->resolves($field) || isset(($plan['context']['lock'] ?? [])[$field['key']])) {
                    continue;
                }
                $counts = [];
                foreach ($file->rows as $i => $_) {
                    $cell = trim((string) ($file->row($i)[$header] ?? ''));
                    if ($cell !== '') {
                        $counts[$cell] = ($counts[$cell] ?? 0) + 1;
                    }
                }
                foreach ($counts as $cell => $n) {
                    $r = $resolver->resolve($field, (string) $cell);
                    if ($r['state'] !== 'ok') {
                        $out[] = ['field' => $field['key'], 'label' => ModuleImport::label($field), 'refers' => $field['refers'], 'value' => (string) $cell, 'rows' => $n, 'state' => $r['state'],
                            'candidates' => $r['candidates'] ?? [], 'options' => $field['refers'] === null ? $resolver->options($field) : []];
                    }
                }
            }

            return ['values' => $out];
        });
    }

    public function check(Request $request, string $module): JsonResponse
    {
        $import = $this->import($module);
        $plan = $this->plan($request);

        return $this->answer(function () use ($request, $import, $plan) {
            $file = ImportFile::open((string) $request->input('token'), $import->module, $this->org());
            [$r] = $this->dryRun($import, $file, $plan);
            if ($r['refused'] !== null) {
                throw new ApplicationException($r['refused']);
            }

            return ['rows' => count($file->rows), 'new' => $r['new'], 'existing' => $r['updated'] + $r['skipped'], 'wrong' => $r['wrong'],
                'wrong_rows' => array_values(array_filter($r['rows'], fn ($x) => $x['kind'] === 'wrong'))];
        });
    }

    public function start(Request $request, string $module): JsonResponse
    {
        $import = $this->import($module);
        $plan = $this->plan($request);
        $token = (string) $request->input('token');

        try {
            $file = ImportFile::open($token, $import->module, $this->org()); // the user's own file, still kept
        } catch (ApplicationException $e) {
            return response()->json(Helpers::error($e->getMessage(), 422), 422);
        }
        ImportMappingsModel::query()->updateOrCreate(
            ['user_id' => (int) Auth::id(), 'organization_id' => $this->org(), 'module' => $import->module],
            ['mapping' => $plan['mapping']]
        );
        if (($held = $this->askFor($import, $file, $plan)) !== null) {
            return response()->json($held, $held['code']);
        }
        if (app()->bound(ImportRuns::class)) {
            return response()->json(Helpers::success(app(ImportRuns::class)->start($import->module, $token, $plan, $import->permission()), 'We will let you know when it is done', 202), 202);
        }
        $r = app(ModuleImporter::class)->run($import, $file, $plan, false);
        ImportFile::forget($token);

        return response()->json(Helpers::success(array_diff_key($r, ['all_rows' => true]), 'Imported'));
    }

    /**
     * What the file would do, as if approved: a dry run that no approval holds back, and the actions of it that wait.
     *
     * @return array{0: array<string, mixed>, 1: list<string>} the result, and the keys (create, edit) that wait
     */
    private function dryRun(ModuleImport $import, ImportFile $file, array $plan): array
    {
        $all = array_map(fn ($key) => "{$import->module}.{$key}", [ModuleSaves::CREATE, ModuleSaves::EDIT]);
        $r = ActionGate::approved($all, fn () => app(ModuleImporter::class)->run($import, $file, $plan, true));
        $waiting = app(ActionApprovals::class)->waiting();
        $does = [ModuleSaves::CREATE => $r['new'] > 0, ModuleSaves::EDIT => $r['updated'] > 0];

        return [$r, array_values(array_filter(array_keys($does), fn ($key) => $does[$key] && in_array("{$import->module}.{$key}", $waiting, true)))];
    }

    /** The file as one request, when creating or changing its records waits for approval; null when nothing of it does. */
    private function askFor(ModuleImport $import, ImportFile $file, array $plan): ?array
    {
        $waiting = app(ActionApprovals::class)->waiting();
        if (array_intersect(["{$import->module}.".ModuleSaves::CREATE, "{$import->module}.".ModuleSaves::EDIT], $waiting) === []) {
            return null;
        }
        [$r, $keys] = $this->dryRun($import, $file, $plan);
        if ($r['refused'] !== null || $keys === []) {
            return $r['refused'] !== null ? Helpers::error($r['refused'], 422) : null;
        }
        if ($r['wrong'] > 0 && $plan['wrong'] !== 'skip') {
            return Helpers::error(trans_choice('imports.nothingToAsk', $r['wrong'], ['n' => $r['wrong']]), 422);
        }
        $rows = array_map(fn ($x) => ['label' => $x['label'], 'note' => __($x['kind'] === 'new' ? 'imports.rowNew' : 'imports.rowChanged', ['n' => $x['row']])], $r['went_in']);

        return app(ActionApprovals::class)->batch(new PendingBatch($import->module, $keys, $file->name.': '.trans_choice('imports.rows', count($rows), ['n' => count($rows)]), $rows, [],
            null, [$import->permission()], ['kind' => 'import', 'token' => $file->token, 'plan' => $plan, 'permission' => $import->permission()]));
    }

    private function import(string $module): ModuleImport
    {
        $import = ModuleImport::of(Str::studly($module));
        abort_if($import === null, 404, __('This list does not import.'));
        abort_unless(Gate::allows('permission', [$import->permission()]), 403, __('You may not import here.'));

        return $import;
    }

    /** @return array{mapping: array<string, ?string>, values: array<string, array<string, mixed>>, context: array, exists: string, wrong: string} */
    private function plan(Request $request): array
    {
        $valid = $request->validate([
            'token' => ['required', 'string', 'max:64'],
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:100'],
            'values' => ['nullable', 'array'],
            'context' => ['nullable', 'array'],
            'exists' => ['nullable', 'in:skip,update'],
            'wrong' => ['nullable', 'in:nothing,skip'],
        ]);
        $values = [];
        foreach ((array) ($valid['values'] ?? []) as $field => $answers) {
            foreach ((array) $answers as $cell => $means) {
                $values[(string) $field][mb_strtolower(trim((string) $cell))] = $means;
            }
        }

        return ['mapping' => (array) ($valid['mapping'] ?? []), 'values' => $values, 'context' => (array) ($valid['context'] ?? []),
            'exists' => $valid['exists'] ?? 'skip', 'wrong' => $valid['wrong'] ?? 'nothing'];
    }

    /**
     * header => field key (or null): the user's last mapping for a header it knew, else a field whose label (in
     * either language) or key reads the same, case, spaces and a required mark ignored.
     *
     * @return array<string, ?string>
     */
    private function suggest(ModuleImport $import, array $headers): array
    {
        $norm = fn (string $s) => preg_replace('/[\s_*\-]+/u', '', mb_strtolower($s)) ?? '';
        $names = [];
        foreach ($import->fields as $f) {
            foreach ([$f['key'], ...array_map(fn ($code) => ModuleImport::label($f, $code), Languages::codes())] as $n) {
                $names[$norm($n)] ??= $f['key'];
            }
        }
        $remembered = (array) (ImportMappingsModel::query()->where(['user_id' => (int) Auth::id(), 'organization_id' => $this->org(), 'module' => $import->module])->value('mapping') ?? []);
        $out = [];
        $taken = [];
        foreach ($headers as $h) {
            $key = array_key_exists($h, $remembered) ? $remembered[$h] : ($names[$norm($h)] ?? null);
            $key = $key !== null && $import->field((string) $key) && ! in_array($key, $taken, true) ? (string) $key : null;
            $out[$h] = $key;
            if ($key !== null) {
                $taken[] = $key;
            }
        }

        return $out;
    }

    private function org(): ?int
    {
        return CurrentOrganization::instance()->id();
    }

    private function answer(\Closure $work): JsonResponse
    {
        try {
            return response()->json(Helpers::success($work()));
        } catch (ApplicationException $e) {
            return response()->json(Helpers::error($e->getMessage(), 422), 422);
        }
    }
}
