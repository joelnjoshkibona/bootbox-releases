<?php

namespace App\Local\Trail;

/**
 * The location plugin (blutrixx/nativephp-geo-location, 1.2 or later), which Bootbox does not ship: a product that records
 * installs it (docs/guide/10-phone-app.md). Without it every call answers NOT_INSTALLED, so the code and the screens run
 * the same in an app that never records.
 */
class GeoLocationSource implements LocationSource
{
    public const PLUGIN = 'Blutrixx\\GeoLocation\\GeoLocation';

    private ?object $plugin = null;

    public static function installed(): bool
    {
        return class_exists(self::PLUGIN);
    }

    public function checkPermissions(): array
    {
        return $this->with(fn ($p) => $p->checkPermissions());
    }

    public function requestPermissions(bool $background): array
    {
        return $this->with(fn ($p) => $p->requestPermissions($background));
    }

    public function start(string $id, int $intervalSeconds, int $minDistanceMeters, int $maxAccuracyMeters, string $title, string $text): array
    {
        // the plugin reads the accuracy filter from its own config when it starts
        config(['geo-location.max_accuracy_meters' => $maxAccuracyMeters]);

        return $this->with(fn ($p) => $p->startTracking($id, $intervalSeconds, $minDistanceMeters, false, $title, $text));
    }

    public function stop(string $id): array
    {
        return $this->with(fn ($p) => $p->stopTracking($id));
    }

    public function drain(string $id, int $cursor, int $limit): array
    {
        return $this->with(fn ($p) => $p->drain($id, $cursor, $limit)) + ['fixes' => []];
    }

    public function trim(string $id, int $cursor): array
    {
        return $this->with(fn ($p) => $p->trim($id, $cursor));
    }

    public function status(string $id): array
    {
        return $this->with(fn ($p) => $p->status($id));
    }

    public function openSettings(string $page): array
    {
        return $this->with(fn ($p) => $p->openSettings($page));
    }

    private function with(\Closure $call): array
    {
        if (! self::installed()) {
            return ['status' => 'error', 'code' => 'NOT_INSTALLED', 'message' => 'The location plugin is not in this app.'];
        }
        $this->plugin ??= app(self::PLUGIN);

        return (array) $call($this->plugin);
    }
}
