<?php

namespace App\Local;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * the files the phone keeps for records' media columns, under storage/app/local-files. A record holds one as
 * `local:<id>` until the server has it (sync mode: sent after the record as an `attach` change, then the record holds the
 * server's media uuid); with no server it stays here, and backups carry it.
 */
class LocalFiles
{
    public const PREFIX = 'local:';

    /** Keeps a file the user took or picked; answers its reference (`local:<id>`). */
    public function put(string $name, string $mime, string $bytes): string
    {
        $id = strtolower((string) Str::ulid());
        $this->ensureDir();
        file_put_contents($this->path($id), $bytes);
        DB::table('local_files')->insert(['id' => $id, 'name' => mb_substr($name, 0, 255), 'mime' => mb_substr($mime, 0, 120), 'size' => strlen($bytes), 'created_at' => now()]);

        return self::PREFIX.$id;
    }

    /** @return array{id: string, name: string, mime: string, size: int, bytes: string}|null */
    public function get(string $ref): ?array
    {
        $id = self::idOf($ref);
        $row = $id ? DB::table('local_files')->where('id', $id)->first() : null;
        if (! $row || ! is_file($this->path($id))) {
            return null;
        }

        return ['id' => $id, 'name' => $row->name, 'mime' => $row->mime, 'size' => (int) $row->size, 'bytes' => (string) file_get_contents($this->path($id))];
    }

    /** Keeps a file that is on the disk already, without reading it: it is moved here. */
    public function adopt(string $name, string $mime, string $path): string
    {
        $id = strtolower((string) Str::ulid());
        $this->ensureDir();
        $size = filesize($path);
        abort_unless(rename($path, $this->path($id)), 507, 'This phone has no room left.');
        DB::table('local_files')->insert(['id' => $id, 'name' => mb_substr($name, 0, 255), 'mime' => mb_substr($mime, 0, 120), 'size' => $size, 'created_at' => now()]);

        return self::PREFIX.$id;
    }

    /** Where a kept file lies, to read a part of it. */
    public function whereIs(string $ref): ?string
    {
        $id = self::idOf($ref);

        return $id !== null && is_file($this->path($id)) ? $this->path($id) : null;
    }

    public function mimeOf(string $ref): string
    {
        return (string) (DB::table('local_files')->where('id', self::idOf($ref))->value('mime') ?? 'application/octet-stream');
    }

    public function forget(string $ref): void
    {
        $id = self::idOf($ref);
        if ($id === null) {
            return;
        }
        DB::table('local_files')->where('id', $id)->delete();
        @unlink($this->path($id));
    }

    /** Every file and where it lies, for a backup. @return list<array{id: string, name: string, mime: string, path: string}> */
    public function all(): array
    {
        return DB::table('local_files')->orderBy('id')->get()
            ->filter(fn ($f) => is_file($this->path($f->id)))
            ->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'mime' => $f->mime, 'path' => $this->path($f->id)])
            ->values()->all();
    }

    /** One part of a file from a backup. It lies beside the files until `settle`, so one that fails changes nothing here. */
    public function waiting(string $id, int $at, string $bytes): bool
    {
        $this->ensureDir();
        $path = $this->path($id).'.new';
        if (self::idOf(self::PREFIX.$id) === null || ($at > 0 && (clearstatcache(true, $path) ?? true) && (! is_file($path) || filesize($path) !== $at))) {
            return false;
        }

        return file_put_contents($path, $bytes, $at > 0 ? FILE_APPEND : 0) === strlen($bytes);
    }

    /** The files of a backup take the place of those that are here. @param list<array{id: string, name: string, mime: string, size: int}> $files */
    public function settle(array $files): void
    {
        foreach (DB::table('local_files')->pluck('id') as $id) {
            @unlink($this->path($id));
        }
        DB::table('local_files')->delete();
        foreach ($files as $f) {
            rename($this->path($f['id']).'.new', $this->path($f['id']));
            DB::table('local_files')->insert(['id' => $f['id'], 'name' => $f['name'], 'mime' => $f['mime'], 'size' => $f['size'], 'created_at' => now()]);
        }
    }

    /** What a restore that failed left waiting. */
    public function dropWaiting(): void
    {
        array_map('unlink', glob(storage_path('app/local-files/*.new')) ?: []);
    }

    /** Puts back the files an older backup carried whole (after the records), replacing what is here. */
    public function restore(array $files): void
    {
        foreach (DB::table('local_files')->pluck('id') as $id) {
            @unlink($this->path($id));
        }
        DB::table('local_files')->delete();
        $this->ensureDir();
        foreach ($files as $f) {
            $id = self::idOf(self::PREFIX.($f['id'] ?? ''));
            $bytes = base64_decode((string) ($f['data'] ?? ''), true);
            if ($id === null || $bytes === false) {
                continue;
            }
            file_put_contents($this->path($id), $bytes);
            DB::table('local_files')->insert(['id' => $id, 'name' => (string) ($f['name'] ?? $id), 'mime' => (string) ($f['mime'] ?? 'application/octet-stream'), 'size' => strlen($bytes), 'created_at' => now()]);
        }
    }

    /** The id in a `local:<id>` reference, or null for anything else (a server uuid, empty). */
    public static function idOf(mixed $ref): ?string
    {
        return is_string($ref) && preg_match('/^local:([0-9a-z]{26})$/', $ref, $m) ? $m[1] : null;
    }

    private function path(string $id): string
    {
        return storage_path("app/local-files/{$id}");
    }

    private function ensureDir(): void
    {
        if (! is_dir(storage_path('app/local-files'))) {
            mkdir(storage_path('app/local-files'), 0700, true);
        }
    }
}
