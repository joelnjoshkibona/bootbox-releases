<?php

namespace App\Platform\Support;

use GeoIp2\Database\Reader;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper around a local MaxMind GeoLite2 country database (see
 * config/geoip.php). A bad/missing lookup must never block the caller --
 * every failure mode (file not downloaded yet, private/local IP, IP not in
 * the database, corrupt file) returns null instead of throwing, since the
 * only caller today (ConfirmOtpService, on every real login) cannot be
 * allowed to fail a login because of a reporting-only side effect.
 */
class GeoIpService
{
    private static ?Reader $reader = null;

    private static ?Reader $cityReader = null;

    private static bool $unavailableLogged = false;

    public function resolveCountry(string $ip): ?string
    {
        $reader = $this->reader();
        if (! $reader) {
            return null;
        }

        try {
            return $reader->country($ip)->country->isoCode ?: null;
        } catch (\Throwable $e) {
            // Expected/routine for private IPs (127.0.0.1, 192.168.x.x in
            // local dev) and any address not in the database -- not worth
            // logging per-lookup noise for.
            return null;
        }
    }

    /**
     * Where an address is, for a user to read: "Arusha, Tanzania" when the optional city database is installed,
     * "Tanzania" from the country database, null when neither knows. Never throws, like resolveCountry().
     */
    public function describe(string $ip): ?string
    {
        $cityPath = config('geoip.city_database_path');
        if ($cityPath && file_exists($cityPath)) {
            try {
                $city = (self::$cityReader ??= new Reader($cityPath))->city($ip);
                $place = array_filter([$city->city->name, $city->country->name]);
                if ($place) {
                    return implode(', ', $place);
                }
            } catch (\Throwable) {
                // not in the city database: the country database may still know it
            }
        }

        $reader = $this->reader();
        if (! $reader) {
            return null;
        }

        try {
            return $reader->country($ip)->country->name ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function reader(): ?Reader
    {
        if (self::$reader) {
            return self::$reader;
        }

        $path = config('geoip.database_path');
        if (! $path || ! file_exists($path)) {
            if (! self::$unavailableLogged) {
                self::$unavailableLogged = true;
                Log::info("GeoIP database not found at {$path} -- country resolution disabled until `php artisan geoip:update` runs successfully.");
            }

            return null;
        }

        try {
            return self::$reader = new Reader($path);
        } catch (\Throwable $e) {
            Log::warning('Failed to open GeoIP database: '.$e->getMessage());

            return null;
        }
    }
}
