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

    public function forget(string $ref): void
    {
        $id = self::idOf($ref);
        if ($id === null) {
            return;
        }
        DB::table('local_files')->where('id', $id)->delete();
        @unlink($this->path($id));
    }

    /** Every file, for a backup: [{id, name, mime, data (base64)}]. */
    public function all(): array
    {
        return DB::table('local_files')->orderBy('id')->get()
            ->filter(fn ($f) => is_file($this->path($f->id)))
            ->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'mime' => $f->mime, 'data' => base64_encode((string) file_get_contents($this->path($f->id)))])
            ->values()->all();
    }

    /** Puts back the files a backup carried (after the records), replacing what is here. */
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
