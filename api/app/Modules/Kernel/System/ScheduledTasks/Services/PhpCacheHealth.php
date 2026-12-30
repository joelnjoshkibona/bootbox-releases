<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

/**
 * Has PHP room for the app's compiled code (opcache)? When it is full, each request compiles part of the app again and
 * every page is slow. The cache belongs to the PHP that answers web requests, shared by all its sites, so this is read
 * during a request; the command line has another one. Null when the server doesn't tell: opcache off, or its status barred.
 */
class PhpCacheHealth
{
    /** @return array{full: bool, memory_mb: int, files: int, max_files: int, settings: string}|null */
    public function read(): ?array
    {
        $status = $this->status();
        if (! ($status['opcache_enabled'] ?? false)) {
            return null;
        }
        $memory = $status['memory_usage'];
        $mb = (int) round(($memory['used_memory'] + $memory['free_memory'] + $memory['wasted_memory']) / 1048576);
        $max = (int) $status['opcache_statistics']['max_cached_keys'];

        return [
            'full' => (bool) $status['cache_full'],
            'memory_mb' => $mb,
            'files' => (int) $status['opcache_statistics']['num_cached_scripts'],
            'max_files' => $max,
            'settings' => implode("\n", [ // for php.ini: at least the guide's, and twice what turned out too small
                'opcache.memory_consumption='.max(256, $mb * 2),
                'opcache.interned_strings_buffer=32',
                'opcache.max_accelerated_files='.max(30000, $max * 2),
            ]),
        ];
    }

    /** @return array<string, mixed>|null PHP's own answer, without the list of files */
    protected function status(): ?array
    {
        return function_exists('opcache_get_status') ? (@opcache_get_status(false) ?: null) : null;
    }
}
