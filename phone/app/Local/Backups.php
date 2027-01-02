<?php

namespace App\Local;

use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * On-the-phone mode: this phone is the only copy, so it backs up to a file the user keeps somewhere safe, and
 * restores from one. A backup is JSON (BackupFile): a header (format, app, when) and every record of the store, a module's own
 * store's included (read through its list(), restored through its put()).
 */
class Backups
{
    /** The one-text format of earlier versions, still restored; BackupFile has today's. */
    public const FORMAT = 1;

    /** @return array{name: string, path: string, made_at: string, records: int} */
    public function make(): array
    {
        $made = now();
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $name = Str::slug((string) config('app.name')).'-backup-'.$made->format('Ymd-His').'.json';
        $path = $dir.'/'.$name;
        try {
            $count = BackupFile::write($path, ['app' => config('app.name'), 'made_at' => $made->toIso8601ZuluString()], $this->records(), app(LocalFiles::class)->all());
        } catch (Throwable $e) {
            @unlink($path); // half a backup is none
            throw $e;
        }
        // only the latest few stay on the phone; the user keeps the shared copy
        foreach (array_slice(array_reverse(glob($dir.'/*.json') ?: []), 5) as $old) {
            @unlink($old);
        }
        DB::table('local_meta')->updateOrInsert(['key' => 'last_backup_at'], ['value' => $made->toIso8601ZuluString()]);

        return ['name' => $name, 'path' => $path, 'made_at' => $made->toIso8601ZuluString(), 'records' => $count];
    }

    /** Every record of the store, then those of each module's own store. */
    private function records(): Generator
    {
        $own = app(LocalStore::class)->ownStores();
        foreach (DB::table('local_records')->whereNull('deleted_at')->whereNotIn('module', array_keys($own))->orderBy('module')->orderBy('id')->select(['module', 'id', 'data', 'version'])->lazy(200) as $r) {
            yield ['module' => $r->module, 'id' => $r->id, 'version' => $r->version, 'data' => json_decode($r->data, true)];
        }
        foreach ($own as $module => $store) {
            for ($page = 1, $last = 1; $page <= $last; $page++) {
                $answer = $store->list([], ['page' => $page, 'per_page' => 100]);
                $last = (int) ($answer['meta']['last_page'] ?? 1);
                foreach ($answer['data'] ?? [] as $record) {
                    yield ['module' => $module, 'id' => (string) $record['uuid'], 'version' => $record['version'] ?? null, 'data' => $record];
                }
            }
        }
    }

    /** Replaces everything on the phone with the backup's. One that is damaged changes nothing. */
    public function restore(string $path): int
    {
        if (! BackupFile::is($path)) {
            return $this->restoreWhole((string) file_get_contents($path));
        }
        $files = app(LocalFiles::class);
        try {
            // all of it is read and its files laid ready first; what is here goes only then
            $kept = [];
            foreach (BackupFile::read($path) as [$part, $entry]) {
                if ($part === 'records') {
                    self::isRecord($entry) || BackupFile::damaged();
                } elseif (isset($entry['size'])) {
                    $kept[(string) $entry['id']] = ['id' => (string) $entry['id'], 'name' => (string) $entry['name'], 'mime' => (string) $entry['mime'], 'size' => (int) $entry['size'], 'has' => 0];
                    $files->waiting((string) $entry['id'], 0, '') || BackupFile::damaged();
                } else {
                    $bytes = base64_decode((string) ($entry['data'] ?? ''), true);
                    $id = (string) ($entry['id'] ?? '');
                    $bytes !== false && isset($kept[$id]) && $files->waiting($id, (int) $entry['at'], $bytes) || BackupFile::damaged();
                    $kept[$id]['has'] += strlen($bytes);
                }
            }
            foreach ($kept as $f) {
                $f['has'] === $f['size'] || BackupFile::damaged();
            }

            return Writes::transaction(function () use ($path, $files, $kept) {
                $n = $this->replaceRecords((function () use ($path) {
                    foreach (BackupFile::read($path) as [$part, $entry]) {
                        if ($part !== 'records') {
                            return;
                        }
                        yield $entry;
                    }
                })());
                $files->settle(array_values($kept));

                return $n;
            });
        } finally {
            $files->dropWaiting();
        }
    }

    private static function isRecord(mixed $r): bool
    {
        return is_array($r) && is_string($r['module'] ?? null) && is_string($r['id'] ?? null) && is_array($r['data'] ?? null);
    }

    /** @param iterable<array> $records */
    private function replaceRecords(iterable $records): int
    {
        DB::table('local_records')->delete();
        $own = app(LocalStore::class)->ownStores();
        foreach ($own as $store) {
            $store->forget();
        }
        $n = 0;
        foreach (LazyCollection::make(fn () => yield from $records)->chunk(200) as $chunk) {
            $generic = [];
            foreach ($chunk as $r) {
                $n++;
                isset($own[$r['module']]) ? $own[$r['module']]->put($r['id'], $r['data']) : $generic[] = ['module' => $r['module'], 'id' => $r['id'], 'data' => json_encode($r['data']), 'version' => $r['version'] ?? null, 'updated_at' => now()];
            }
            DB::table('local_records')->insert($generic);
        }

        return $n;
    }

    /** A backup of an earlier version of the app: one JSON text with its files whole. */
    private function restoreWhole(string $json): int
    {
        $backup = json_decode($json, true);
        if (! is_array($backup) || ($backup['format'] ?? null) !== self::FORMAT || ! is_array($backup['records'] ?? null)) {
            throw ValidationException::withMessages(['file' => ['This is not a backup this app made.']]);
        }
        foreach ($backup['records'] as $r) {
            if (! self::isRecord($r)) {
                throw ValidationException::withMessages(['file' => ['The backup is damaged: a record is missing its module, id or data.']]);
            }
        }
        Writes::transaction(function () use ($backup) {
            $this->replaceRecords($backup['records']);
            app(LocalFiles::class)->restore(is_array($backup['files'] ?? null) ? $backup['files'] : []); // the records' files
        });

        return count($backup['records']);
    }

    public function lastBackupAt(): ?string
    {
        return DB::table('local_meta')->where('key', 'last_backup_at')->value('value');
    }
}
