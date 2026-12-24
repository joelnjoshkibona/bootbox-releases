<?php

namespace App\Local\Trail;

/**
 * where the user stayed. The recording writes a fix only when the phone moved (min distance), so a phone lying
 * still writes nothing: a stop is a run of fixes that all lie within `radius` meters of where it began and that spans at
 * least `minMs`, the gap of silence included. Pure arithmetic, so it is tested without a phone.
 */
class Stops
{
    /**
     * @param  list<array{t: int, lat: float, lng: float}>  $fixes  oldest first
     * @return list<array{lat: float, lng: float, arrived_at: int, left_at: int, fixes: int}>
     */
    public static function find(array $fixes, int $radius, int $minMs): array
    {
        $stops = [];
        $n = count($fixes);
        $i = 0;
        while ($i < $n) {
            $j = $i + 1;
            while ($j < $n && self::meters($fixes[$i], $fixes[$j]) <= $radius) {
                $j++;
            }
            $run = array_slice($fixes, $i, $j - $i);
            $last = $run[count($run) - 1];
            if ($minMs <= $last['t'] - $fixes[$i]['t']) {
                $stops[] = [
                    'lat' => round(array_sum(array_column($run, 'lat')) / count($run), 6),
                    'lng' => round(array_sum(array_column($run, 'lng')) / count($run), 6),
                    'arrived_at' => (int) $fixes[$i]['t'],
                    'left_at' => (int) $last['t'],
                    'fixes' => count($run),
                ];
                $i = $j;
            } else {
                $i++;
            }
        }

        return $stops;
    }

    /** The great-circle distance between two fixes, in meters. */
    public static function meters(array $a, array $b): float
    {
        $r = 6_371_000;
        $dLat = deg2rad($b['lat'] - $a['lat']);
        $dLng = deg2rad($b['lng'] - $a['lng']);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($h)));
    }

    /** @param  list<array{lat: float, lng: float}>  $fixes */
    public static function length(array $fixes): float
    {
        $m = 0.0;
        for ($i = 1, $n = count($fixes); $i < $n; $i++) {
            $m += self::meters($fixes[$i - 1], $fixes[$i]);
        }

        return $m;
    }
}
