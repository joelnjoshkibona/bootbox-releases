<?php

namespace App\Local\Trail;

use App\Local\Writes;
use Blutrixx\DeviceUtils\Facades\AppLog;
use Illuminate\Support\Facades\DB;

/**
 * where this phone was. The plugin's foreground service writes each fix to a buffer on the phone, also with the
 * app closed; a run (when the app opens or comes back, when the map opens) reads the buffer, keeps the fixes that are
 * precise enough, works out the stops, and only then frees the buffer, so a failed run keeps nothing half-done and the
 * fixes are read again next time. The fixes and stops stay on the phone until the user deletes them (or signs out of
 * this phone); they are never sent anywhere and never in a backup. The app log says how many fixes each run used, never
 * where they were.
 */
class Trail
{
    public const ID = 'trail';

    private const WANTED = 'trail:wanted';

    private const LAST_RUN = 'trail:last_run';

    private const PAGE = 500;

    public function __construct(private LocationSource $source) {}

    public static function enabled(): bool
    {
        return (bool) config('local.location_trail.enabled');
    }

    /** What the screens show: whether it can record here, what Android allows, whether it records, what is kept. */
    public function status(): array
    {
        $perm = $this->source->checkPermissions();
        $code = ($perm['status'] ?? null) === 'error' ? ($perm['code'] ?? 'ERROR') : null;
        $plugin = $code ? [] : $this->source->status(self::ID);
        $kept = DB::table('trail_fixes')->selectRaw('count(*) as n, min(t) as first, max(t) as last')->first();

        return [
            'installed' => $code !== 'NOT_INSTALLED',
            'on_device' => $code === null,
            'wanted' => $this->wanted(),
            'recording' => (bool) ($plugin['tracking'] ?? false),
            'permissions' => $code ? null : [
                'location' => (bool) ($perm['foreground'] ?? false),
                'precise' => (bool) ($perm['fine'] ?? false),
                'all_the_time' => (bool) ($perm['background'] ?? false),
                'notifications' => (bool) ($perm['notifications'] ?? true),
                'location_on' => (bool) ($perm['locationOn'] ?? true),
                'sdk' => $perm['sdk'] ?? null,
            ],
            'last_fix_at' => isset($plugin['lastFixAt']) ? (int) $plugin['lastFixAt'] : null,
            'last_error' => ($plugin['lastError'] ?? '') !== '' ? (string) $plugin['lastError'] : null,
            'kept' => ['fixes' => (int) $kept->n, 'stops' => DB::table('trail_stops')->count(), 'first' => $kept->first ? (int) $kept->first : null, 'last' => $kept->last ? (int) $kept->last : null],
            'last_run' => json_decode((string) DB::table('local_meta')->where('key', self::LAST_RUN)->value('value'), true),
        ];
    }

    /** Asks Android, then reads what it allows now (the screen reads again when the user comes back from Settings). */
    public function askPermission(bool $allTheTime): array
    {
        $this->source->requestPermissions($allTheTime);
        AppLog::info('location', 'asked: '.($allTheTime ? 'all the time' : 'location'));

        return $this->status();
    }

    /** Starts recording and remembers that the user wants it, so it resumes when the app opens. */
    public function start(string $title, string $text): array
    {
        $this->remember(true);
        $r = $this->source->start(self::ID, (int) config('local.location_trail.interval_seconds'), (int) config('local.location_trail.min_distance_meters'), (int) config('local.location_trail.max_accuracy_meters'), $title, $text);
        AppLog::info('location', 'recording started'.(($r['status'] ?? null) === 'error' ? ' failed: '.($r['code'] ?? '') : ''));

        return $this->status();
    }

    /** Stops recording and keeps what it had written. */
    public function stop(): array
    {
        $this->remember(false);
        $this->source->stop(self::ID);
        AppLog::info('location', 'recording stopped');
        $this->ingest();

        return $this->status();
    }

    /**
     * When the app opens or comes back: recording the user wanted is started again if Android stopped it (from Android
     * 12 the service may not restart from the background), then the buffer is read.
     */
    public function wake(string $title, string $text): array
    {
        $plugin = $this->source->status(self::ID);
        if ($this->wanted() && ($plugin['status'] ?? null) !== 'error' && ! ($plugin['tracking'] ?? false) && ($this->source->checkPermissions()['foreground'] ?? false)) {
            $this->source->start(self::ID, (int) config('local.location_trail.interval_seconds'), (int) config('local.location_trail.min_distance_meters'), (int) config('local.location_trail.max_accuracy_meters'), $title, $text);
            AppLog::info('location', 'recording resumed');
        }
        $this->ingest();

        return $this->status();
    }

    /**
     * One run: read the buffer, keep the fixes and the stops in one transaction, then free the buffer.
     *
     * @return array{read: int, kept: int, imprecise: int, still: int, stops: int}|null null when there is no buffer here
     */
    public function ingest(): ?array
    {
        [$raw, $cursor] = $this->read();
        if ($raw === null) {
            return null;
        }
        $run = ['read' => count($raw), 'kept' => 0, 'imprecise' => 0, 'still' => 0, 'stops' => 0];
        if ($raw !== []) {
            $max = (int) config('local.location_trail.max_accuracy_meters');
            $radius = (int) config('local.location_trail.stop_radius_meters');
            usort($raw, fn ($a, $b) => $a['t'] <=> $b['t']);
            $prev = DB::table('trail_fixes')->orderByDesc('t')->first(['lat', 'lng']);
            $prev = $prev ? ['lat' => (float) $prev->lat, 'lng' => (float) $prev->lng] : null;
            $rows = [];
            foreach ($raw as $f) {
                if ($max > 0 && isset($f['accuracy']) && $f['accuracy'] > $max) {
                    $run['imprecise']++;

                    continue;
                }
                // a phone whose motion sensors felt nothing did not go anywhere: a far fix is the network guessing (indoors)
                if (($f['mv'] ?? null) === 0 && $prev && Stops::meters($prev, $f) > $radius) {
                    $run['still']++;

                    continue;
                }
                $rows[] = ['t' => $f['t'], 'lat' => $f['lat'], 'lng' => $f['lng'], 'accuracy' => $f['accuracy'] ?? null, 'provider' => $f['provider']];
                $prev = $f;
            }
            Writes::transaction(function () use ($rows, &$run) {
                foreach (array_chunk($rows, 200) as $chunk) {
                    $run['kept'] += DB::table('trail_fixes')->insertOrIgnore($chunk);
                }
                $run['stops'] = $this->restop($rows === [] ? null : $rows[0]['t']);
            });
        }
        if ($cursor > 0) {
            $this->source->trim(self::ID, $cursor);
        }
        if ($raw !== []) {
            $at = now()->getTimestampMs();
            DB::table('local_meta')->updateOrInsert(['key' => self::LAST_RUN], ['value' => json_encode(['at' => $at] + $run)]);
            AppLog::info('location', "run: {$run['read']} fixes read, {$run['kept']} kept, {$run['imprecise']} imprecise, {$run['still']} while still, {$run['stops']} stops");
        }

        return $run;
    }

    /**
     * One day of the trail, from `$from` to `$to` (epoch ms; the interface works out the day in the phone's time zone):
     * the path, the stops that touch the day, its length, and where the trail begins (so the screen knows how far back to go).
     */
    public function day(int $from, int $to): array
    {
        $path = DB::table('trail_fixes')->whereBetween('t', [$from, $to - 1])->orderBy('t')->get(['t', 'lat', 'lng', 'accuracy'])
            ->map(fn ($f) => ['t' => (int) $f->t, 'lat' => (float) $f->lat, 'lng' => (float) $f->lng, 'accuracy' => $f->accuracy === null ? null : (float) $f->accuracy])->all();
        $stops = DB::table('trail_stops')->where('arrived_at', '<', $to)->where('left_at', '>=', $from)->orderBy('arrived_at')->get(['lat', 'lng', 'arrived_at', 'left_at', 'fixes'])
            ->map(fn ($s) => ['lat' => (float) $s->lat, 'lng' => (float) $s->lng, 'arrived_at' => (int) $s->arrived_at, 'left_at' => (int) $s->left_at, 'fixes' => (int) $s->fixes])->all();
        $first = DB::table('trail_fixes')->min('t');

        return ['path' => $path, 'stops' => $stops, 'meters' => (int) round(Stops::length($path)), 'first' => $first === null ? null : (int) $first];
    }

    /** Deletes every fix and stop kept here, and what the recording had not handed over yet. Recording goes on if it was on. */
    public function delete(): void
    {
        [$raw, $cursor] = $this->read();
        if ($cursor > 0) {
            $this->source->trim(self::ID, $cursor);
        }
        $n = DB::table('trail_fixes')->count();
        Writes::transaction(function () {
            DB::table('trail_fixes')->delete();
            DB::table('trail_stops')->delete();
            DB::table('local_meta')->where('key', self::LAST_RUN)->delete();
        });
        AppLog::info('location', "trail deleted: {$n} fixes".($raw ? ', '.count($raw).' not yet read' : ''));
    }

    /** Signing out of this phone: the next user sees nothing of this one's trail, and nothing records for them. */
    public function forget(): void
    {
        if ($this->wanted()) {
            $this->remember(false);
            $this->source->stop(self::ID);
        }
        $this->delete();
    }

    /** @return array{0: list<array{t: int, lat: float, lng: float, accuracy?: float, provider: string, mv?: int}>|null, 1: int} */
    private function read(): array
    {
        $fixes = [];
        $cursor = 0;
        do {
            $r = $this->source->drain(self::ID, $cursor, self::PAGE);
            if (($r['status'] ?? null) === 'error') {
                return [null, 0];
            }
            foreach ($r['fixes'] ?? [] as $f) {
                if (is_array($f) && is_numeric($f['lat'] ?? null) && is_numeric($f['lng'] ?? null) && is_numeric($f['t'] ?? null) && abs((float) $f['lat']) <= 90 && abs((float) $f['lng']) <= 180 && ((float) $f['lat'] != 0.0 || (float) $f['lng'] != 0.0)) {
                    $fixes[] = array_filter([
                        't' => (int) $f['t'], 'lat' => (float) $f['lat'], 'lng' => (float) $f['lng'],
                        'accuracy' => is_numeric($f['accuracy'] ?? null) ? (float) $f['accuracy'] : null,
                        'provider' => substr((string) ($f['provider'] ?? 'unknown'), 0, 16) ?: 'unknown',
                        'mv' => isset($f['mv']) ? (int) $f['mv'] : null,
                    ], fn ($v) => $v !== null);
                }
            }
            $next = (int) ($r['cursor'] ?? $cursor);
            $more = count($r['fixes'] ?? []) >= self::PAGE && $next > $cursor;
            $cursor = $next;
        } while ($more);

        return [$fixes, $cursor];
    }

    /** The stops from the last one on (it may have grown) or from the oldest new fix, whichever is earlier. */
    private function restop(?int $since): int
    {
        $last = DB::table('trail_stops')->max('arrived_at');
        $from = (int) min(array_filter([$last, $since], fn ($v) => $v !== null) ?: [0]);
        // a stop that was still going on at that moment is worked out again from its start
        $from = (int) min($from, DB::table('trail_stops')->where('left_at', '>=', $from)->min('arrived_at') ?? $from);
        DB::table('trail_stops')->where('left_at', '>=', $from)->delete();
        $fixes = DB::table('trail_fixes')->where('t', '>=', $from)->orderBy('t')->get(['t', 'lat', 'lng'])
            ->map(fn ($f) => ['t' => (int) $f->t, 'lat' => (float) $f->lat, 'lng' => (float) $f->lng])->all();
        $stops = Stops::find($fixes, (int) config('local.location_trail.stop_radius_meters'), (int) config('local.location_trail.stop_minutes') * 60_000);
        foreach ($stops as $s) {
            DB::table('trail_stops')->insert($s);
        }

        return count($stops);
    }

    private function wanted(): bool
    {
        return DB::table('local_meta')->where('key', self::WANTED)->value('value') === '1';
    }

    private function remember(bool $on): void
    {
        DB::table('local_meta')->updateOrInsert(['key' => self::WANTED], ['value' => $on ? '1' : '0']);
    }
}
