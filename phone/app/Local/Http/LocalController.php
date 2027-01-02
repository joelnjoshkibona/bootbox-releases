<?php

namespace App\Local\Http;

use App\Http\Controllers\Controller;
use App\Local\Backups;
use App\Local\LocalFiles;
use App\Local\LocalStore;
use App\Local\Pieces;
use App\Local\SyncQueue;
use App\Local\Writes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Native\Mobile\Facades\Share;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * /api/local/*: the interface's data layer in on-the-phone and sync modes. Reachable only from this app.
 * Answers are shaped like the API's ({ status, code, message, data }), so the screens read them the same way.
 */
class LocalController extends Controller
{
    public function __construct(private LocalStore $store, private SyncQueue $queue, private LocalFiles $files) {}

    public function list(Request $request, string $module): JsonResponse
    {
        return $this->ok($this->store->list($this->module($module), (array) $request->query('filters', []), (array) $request->query('params', [])));
    }

    public function view(string $module, string $id): JsonResponse
    {
        $record = $this->store->view($this->module($module), $id);
        abort_if($record === null, 404, 'Not found on this phone.');

        return $this->ok($record);
    }

    public function save(Request $request, string $module): JsonResponse
    {
        $module = $this->writable($this->module($module));
        $id = $request->input('id');
        $sync = $this->syncing();
        $saved = Writes::transaction(function () use ($request, $module, $id, $sync) {
            $saved = $this->store->save($module, (array) $request->input('record', []), $id ? (string) $id : null, ! $sync);
            if ($sync) {
                // a file kept on the phone goes after its record, as its own change; the record goes without it
                $local = array_filter($saved['record'], fn ($v) => LocalFiles::idOf($v) !== null);
                // a create from a form opened with settings keeps them, for the server to check (src/app/forms.ts)
                $context = $saved['op'] === 'create' ? $this->formContext($request->input('context')) : null;
                $this->queue->add($module, $saved['op'], $saved['record']['uuid'], array_diff_key($saved['record'], $local), $saved['version'], $context);
                foreach ($local as $column => $ref) {
                    $this->queue->attach($module, $saved['record']['uuid'], (string) $column, (string) $ref);
                }
            }

            return $saved;
        });

        return $this->ok($saved['record'], $saved['op'] === 'create' ? 201 : 200);
    }

    public function delete(string $module, string $id): JsonResponse
    {
        $module = $this->writable($this->module($module));
        Writes::transaction(function () use ($module, $id) {
            $version = $this->store->delete($module, $id);
            if ($this->syncing()) {
                $this->queue->add($module, 'delete', $id, null, $version);
            }
        });

        return $this->ok(null);
    }

    /**
     * POST /api/local/{module}/{id}/action { name, changes, input }: the action's declared changes (its status, its
     * fields) applied to the phone's copy at once; in sync mode it is queued as an action, which the server runs through
     * its own service on Sync now.
     */
    public function action(Request $request, string $module, string $id): JsonResponse
    {
        $module = $this->writable($this->module($module));
        $valid = $request->validate(['name' => ['required', 'string', 'max:80'], 'changes' => ['nullable', 'array'], 'input' => ['nullable', 'array']]);
        $sync = $this->syncing();
        $record = Writes::transaction(function () use ($module, $id, $valid, $sync) {
            $patched = $this->store->patch($module, $id, (array) ($valid['changes'] ?? []), ! $sync);
            if ($sync) {
                $this->queue->add($module, 'action', $id, ['name' => $valid['name'], 'input' => (array) ($valid['input'] ?? [])], $patched['version']);
            }

            return $patched['record'];
        });

        return $this->ok($record);
    }

    public function syncState(Backups $backups): JsonResponse
    {
        return $this->ok(['mode' => config('local.mode'), 'last_backup_at' => $backups->lastBackupAt()] + $this->queue->state());
    }

    public function outbox(): JsonResponse
    {
        return $this->ok(['changes' => $this->queue->outbox(), 'cursor' => $this->queue->cursor()]);
    }

    public function results(Request $request): JsonResponse
    {
        $request->validate(['results' => ['present', 'array']]);

        return $this->ok($this->queue->results($request->input('results')));
    }

    public function changes(Request $request): JsonResponse
    {
        $request->validate(['changes' => ['present', 'array'], 'cursor' => ['nullable', 'string']]);

        $applied = $this->queue->changes($request->input('changes'), $request->input('cursor'));

        return $this->ok(['applied' => $applied, 'heard' => $this->queue->heard()]);
    }

    public function decide(string $ulid, string $choice): JsonResponse
    {
        match ($choice) {
            'keep-mine' => $this->queue->keepMine($ulid),
            'use-theirs' => $this->queue->useTheirs($ulid),
            'retry' => $this->queue->retry($ulid),
            'discard' => $this->queue->discard($ulid),
        };

        return $this->ok($this->queue->state());
    }

    public function forget(): JsonResponse
    {
        $this->queue->forget();

        return $this->ok(null);
    }

    /** POST /api/local/files { name, mime, data (base64) }: keeps a photo or file for a media column; answers its `local:` reference. */
    public function putFile(Request $request): JsonResponse
    {
        $valid = $request->validate(['name' => ['required', 'string', 'max:255'], 'mime' => ['required', 'string', 'max:120'], 'data' => ['required', 'string']]);
        $bytes = base64_decode($valid['data'], true);
        abort_if($bytes === false || $bytes === '', 422, 'The file could not be read.');

        return $this->ok(['ref' => $this->files->put($valid['name'], $valid['mime'], $bytes)], 201);
    }

    /** GET /api/local/files/{id}: the file itself, for its thumbnail and preview. */
    public function file(string $id): Response
    {
        $file = $this->files->get(LocalFiles::PREFIX.$id);
        abort_if($file === null, 404, 'Not on this phone.');

        return response($file['bytes'], 200, ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    public function backup(Request $request, Backups $backups): JsonResponse
    {
        abort_unless(config('local.mode') === 'phone', 404);
        $made = $backups->make();
        if ($request->boolean('share')) {
            Share::file($made['name'], $made['name'], $made['path']); // in the app: Android's share list (save to Files, Drive, WhatsApp…)
        }

        return $this->ok(['name' => $made['name'], 'made_at' => $made['made_at'], 'records' => $made['records'], 'url' => '/api/local/backup/'.$made['name']]);
    }

    public function download(string $name): BinaryFileResponse
    {
        abort_unless(config('local.mode') === 'phone' && preg_match('/^[a-z0-9-]+-backup-\d{8}-\d{6}\.json$/', $name), 404);
        $path = storage_path('app/backups/'.$name);
        abort_unless(is_file($path), 404);

        return response()->download($path, $name, ['Content-Type' => 'application/json']);
    }

    public function restore(Request $request, Backups $backups, Pieces $pieces): JsonResponse
    {
        abort_unless(config('local.mode') === 'phone', 404);
        $request->validate(['file' => ['required_without:key', 'file'], 'key' => ['required_without:file', 'uuid'], 'size' => ['required_with:key', 'integer', 'min:1']]);
        $path = $request->filled('key') ? $pieces->whole((string) $request->input('key'), $request->integer('size')) : $request->file('file')->getPathname();
        try {
            return $this->ok(['records' => $backups->restore($path)]);
        } finally {
            $request->filled('key') && @unlink($path);
        }
    }

    /**
     * A form's settings as a save sent them: only their lock and hide, each a map of field to value.
     *
     * @return array{lock?: array<string, string|int>, hide?: array<string, string|int>}|null
     */
    private function formContext(mixed $context): ?array
    {
        if (! is_array($context)) {
            return null;
        }
        $kept = array_filter(array_intersect_key($context, ['lock' => true, 'hide' => true]), fn ($bag) => is_array($bag) && $bag !== []);

        return $kept === [] ? null : array_map(fn (array $bag) => array_filter($bag, fn ($v) => is_string($v) || is_int($v)), $kept);
    }

    private function syncing(): bool
    {
        return config('local.mode') === 'sync';
    }

    private function module(string $module): string
    {
        abort_unless(in_array(config('local.mode'), ['phone', 'sync'], true), 404, 'This app keeps no data on the phone (APP_DATA_MODE=connected).');
        abort_unless((bool) preg_match('/^[A-Z][A-Za-z0-9]{0,79}$/', $module), 404);

        return $module;
    }

    /** what the server sends read-only (reference data) is never changed on the phone. */
    private function writable(string $module): string
    {
        abort_if(in_array($module, $this->queue->references(), true), 409, "{$module} is read-only on this phone: it comes from the server.");

        return $module;
    }

    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'code' => $code, 'message' => 'OK', 'data' => $data], $code);
    }
}
