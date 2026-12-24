<?php

namespace App\Update;

/**
 * which bundle update this app runs. A bundle carries `bundle.json` ({ code, bundle, version, notes }) at the app's
 * root; the APK's own files have none, which is bundle 0.
 */
class InstalledBundle
{
    /** @return array{number:int, notes:list<string>} */
    public function read(): array
    {
        $file = base_path('bundle.json');
        $meta = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];

        return [
            'number' => max(0, (int) ($meta['bundle'] ?? 0)),
            'notes' => array_values(array_filter((array) ($meta['notes'] ?? []), fn ($n) => is_string($n) && $n !== '')),
        ];
    }
}
