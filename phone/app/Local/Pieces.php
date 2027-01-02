<?php

namespace App\Local;

/**
 * A large file that comes in pieces: this server takes 16 MB in one message (post_max_size), and holding a whole file in
 * memory stops PHP for good. Each piece says where it starts, so one that is sent twice is written once.
 */
class Pieces
{
    /** Writes one piece; answers how much there is now. */
    public function put(string $key, int $at, string $bytes): int
    {
        $path = $this->path($key);
        clearstatcache(true, $path);
        abort_if($bytes === '' || $at > (is_file($path) ? filesize($path) : 0), 422, 'The file could not be read.');
        if ($at === 0) {
            $this->clear();
        }
        $file = fopen($path, $at === 0 ? 'wb' : 'r+b');
        fseek($file, $at);
        $written = fwrite($file, $bytes);
        fclose($file);
        abort_unless($written === strlen($bytes), 507, 'This phone has no room left.');

        return $at + $written;
    }

    /** Where the file lies once all of it is here. Whoever asks moves it or deletes it. */
    public function whole(string $key, int $size): string
    {
        $path = $this->path($key);
        clearstatcache(true, $path);
        abort_unless(is_file($path) && filesize($path) === $size, 422, 'The file did not arrive whole.');

        return $path;
    }

    /** Pieces a closed app left behind: a day is longer than any file takes. */
    private function clear(): void
    {
        foreach (glob(storage_path('app/pieces/*')) ?: [] as $old) {
            if (filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }
    }

    private function path(string $key): string
    {
        $dir = storage_path('app/pieces');
        is_dir($dir) || mkdir($dir, 0700, true);

        return "{$dir}/{$key}";
    }
}
