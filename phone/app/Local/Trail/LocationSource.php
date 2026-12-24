<?php

namespace App\Local\Trail;

/**
 * what the trail needs from the phone's location recording. GeoLocationSource is the real one (the
 * blutrixx/nativephp-geo-location plugin, when the product installed it); tests bind their own. Every method answers an
 * array; a failure is ['status' => 'error', 'code' => …, 'message' => …] (NOT_INSTALLED, NOT_ON_DEVICE, …).
 */
interface LocationSource
{
    /** @return array{foreground?: bool, fine?: bool, background?: bool, notifications?: bool, locationOn?: bool, tracking?: bool, sdk?: int} */
    public function checkPermissions(): array;

    /** Location first; with $background, "all the time" (a dialog on Android 10, the app's Settings page from Android 11). */
    public function requestPermissions(bool $background): array;

    public function start(string $id, int $intervalSeconds, int $minDistanceMeters, int $maxAccuracyMeters, string $title, string $text): array;

    public function stop(string $id): array;

    /** @return array{fixes: array<int, array<string, mixed>>, cursor?: int, count?: int} */
    public function drain(string $id, int $cursor, int $limit): array;

    public function trim(string $id, int $cursor): array;

    /** @return array{tracking?: bool, lastFixAt?: int, fixes?: int, providers?: string, lastError?: string} */
    public function status(string $id): array;

    /** @param  'location'|'app'  $page */
    public function openSettings(string $page): array;
}
