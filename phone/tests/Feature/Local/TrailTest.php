<?php

namespace Tests\Feature\Local;

use App\Local\Trail\GeoLocationSource;
use App\Local\Trail\LocationSource;
use App\Local\Trail\Stops;
use Blutrixx\DeviceUtils\Facades\AppLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * the trail. Off unless the app switches it on; without the plugin it says so; a run keeps the precise fixes and
 * the stops in one go and only then frees the buffer; a day reads back; Delete the trail and signing out leave nothing;
 * the log counts fixes and never says where they were.
 */
class TrailTest extends TestCase
{
    use RefreshDatabase;

    /** 07:00 on 3 November 2026 in Dar es Salaam (UTC+3), in ms. */
    private const DAY = 1_793_678_400_000;

    private array $log = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['local.location_trail.enabled' => true]);
        $log = &$this->log;
        AppLog::swap(new class($log)
        {
            public function __construct(public array &$lines) {}

            public function info(string $tag, string $m): void
            {
                $this->lines[] = "$tag $m";
            }

            public function warn(string $tag, string $m): void
            {
                $this->lines[] = "$tag $m";
            }

            public function error(string $tag, string $m): void
            {
                $this->lines[] = "$tag $m";
            }
        });
    }

    /** A phone: Android's answers and the plugin's buffer, in memory. */
    private function phone(array $perm = ['foreground' => true, 'fine' => true, 'background' => false, 'notifications' => true, 'locationOn' => true, 'sdk' => 29]): object
    {
        $fake = new class($perm) implements LocationSource
        {
            public array $buffer = [];

            public bool $tracking = false;

            public array $started = [];

            public array $asked = [];

            public array $trims = [];

            public function __construct(public array $perm) {}

            public function checkPermissions(): array
            {
                return $this->perm + ['tracking' => $this->tracking];
            }

            public function requestPermissions(bool $background): array
            {
                $this->asked[] = $background;

                return ['asked' => $background ? 'background' : 'foreground'];
            }

            public function start(string $id, int $i, int $d, int $a, string $title, string $text): array
            {
                $this->tracking = true;
                $this->started[] = compact('id', 'i', 'd', 'a', 'title', 'text');

                return ['status' => 'success'];
            }

            public function stop(string $id): array
            {
                $this->tracking = false;

                return ['status' => 'success'];
            }

            /** The cursor is the number of fixes read (the real one is a byte offset). */
            public function drain(string $id, int $cursor, int $limit): array
            {
                $fixes = array_slice($this->buffer, $cursor, $limit);

                return ['fixes' => $fixes, 'cursor' => $cursor + count($fixes), 'count' => count($fixes)];
            }

            public function trim(string $id, int $cursor): array
            {
                $this->trims[] = $cursor;
                $this->buffer = array_slice($this->buffer, $cursor);

                return ['status' => 'success'];
            }

            public function status(string $id): array
            {
                return ['tracking' => $this->tracking, 'lastFixAt' => $this->buffer ? end($this->buffer)['t'] : null];
            }

            public function openSettings(string $page): array
            {
                return ['opened' => $page];
            }
        };
        $this->app->instance(LocationSource::class, $fake);

        return $fake;
    }

    /** A walk: a stop at home (silent for 90 minutes), a walk, an imprecise fix, a stop at work. */
    private function walk(): array
    {
        $m = 60_000;
        $home = ['lat' => -6.80000, 'lng' => 39.28000];
        $f = fn (int $min, float $dLat, float $dLng, float $acc = 12, ?int $mv = null) => array_filter(['lat' => $home['lat'] + $dLat, 'lng' => $home['lng'] + $dLng, 't' => self::DAY + $min * $m, 'accuracy' => $acc, 'provider' => 'gps', 'mv' => $mv], fn ($v) => $v !== null);

        return [
            $f(0, 0, 0), $f(90, 0.0002, 0), // home: one fix, then nothing while still, then 22 m on leaving
            $f(92, 0.002, 0), $f(94, 0.004, 0.001), $f(95, 0.006, 0.002, 900), $f(96, 0.006, 0.002), $f(98, 0.008, 0.003),
            $f(100, 0.010, 0.004), $f(160, 0.0101, 0.0041), $f(161, 0.040, 0.040, 30, 0), // work; then a far network guess while still
        ];
    }

    public function test_it_is_off_unless_the_app_switches_it_on(): void
    {
        config(['local.location_trail.enabled' => false]);
        $this->getJson('/api/local/trail/status')->assertNotFound();
        $this->postJson('/api/local/trail/start')->assertNotFound();
    }

    /** Here there is no phone to record on, whether or not the product installed the plugin. */
    public function test_where_it_cannot_record_the_screens_know_and_nothing_breaks(): void
    {
        $s = $this->getJson('/api/local/trail/status')->assertOk()->json('data');
        $this->assertSame([GeoLocationSource::installed(), false, null, false], [$s['installed'], $s['on_device'], $s['permissions'], $s['recording']]);
        $this->getJson('/api/local/trail/day?from='.self::DAY.'&to='.(self::DAY + 86_400_000))->assertOk()->assertJsonPath('data.path', []);
        $this->postJson('/api/local/trail/wake')->assertOk();
        $this->deleteJson('/api/local/trail')->assertOk();
    }

    public function test_a_run_keeps_the_precise_fixes_and_the_stops_then_frees_the_buffer(): void
    {
        $phone = $this->phone();
        $phone->buffer = $this->walk();

        $this->postJson('/api/local/trail/wake')->assertOk();

        $this->assertSame(8, DB::table('trail_fixes')->count(), 'the 900 m fix and the far guess of a still phone are not kept');
        $this->assertSame([], $phone->buffer, 'the buffer is freed once the fixes are saved');
        $stops = DB::table('trail_stops')->orderBy('arrived_at')->get();
        $this->assertCount(2, $stops);
        $this->assertSame([self::DAY, self::DAY + 90 * 60_000, 2], [(int) $stops[0]->arrived_at, (int) $stops[0]->left_at, (int) $stops[0]->fixes], 'home: the silence of a still phone counts');
        $this->assertSame(self::DAY + 160 * 60_000, (int) $stops[1]->left_at);

        $s = $this->getJson('/api/local/trail/status')->assertOk()->json('data');
        $this->assertSame(['read' => 10, 'kept' => 8, 'imprecise' => 1, 'still' => 1, 'stops' => 2], array_diff_key($s['last_run'], ['at' => 1]));
        $this->assertSame(8, $s['kept']['fixes']);
    }

    public function test_a_failed_run_keeps_nothing_half_done_and_reads_the_fixes_again(): void
    {
        $phone = $this->phone();
        $phone->buffer = $this->walk();
        Schema::drop('trail_stops');

        $this->withoutExceptionHandling();
        try {
            $this->postJson('/api/local/trail/wake');
            $this->fail('the run should fail');
        } catch (\Throwable) {
        }
        $this->assertSame(0, DB::table('trail_fixes')->count(), 'no fix without its stops');
        $this->assertCount(10, $phone->buffer, 'the buffer is kept, to be read again');
        $this->assertSame([], $phone->trims);
    }

    public function test_fixes_read_twice_are_kept_once_and_a_stop_that_goes_on_grows(): void
    {
        $phone = $this->phone();
        $walk = $this->walk();
        $phone->buffer = array_slice($walk, 0, 9);
        $this->postJson('/api/local/trail/wake')->assertOk();
        // the save went through but the buffer was not freed: the same fixes come again, with one more at work
        $phone->buffer = [...array_slice($walk, 0, 9), ['lat' => -6.7899, 'lng' => 39.2841, 't' => self::DAY + 200 * 60_000, 'accuracy' => 10, 'provider' => 'gps']];
        $this->postJson('/api/local/trail/wake')->assertOk();

        $this->assertSame(9, DB::table('trail_fixes')->count());
        $this->assertSame(2, DB::table('trail_stops')->count());
        $this->assertSame(self::DAY + 200 * 60_000, (int) DB::table('trail_stops')->max('left_at'), 'the stop at work now lasts until the newest fix');
    }

    public function test_a_day_reads_back_with_its_path_stops_and_length(): void
    {
        $phone = $this->phone();
        $phone->buffer = $this->walk();
        $day = $this->getJson('/api/local/trail/day?from='.self::DAY.'&to='.(self::DAY + 86_400_000))->assertOk()->json('data');

        $this->assertCount(8, $day['path']);
        $this->assertCount(2, $day['stops']);
        $this->assertSame(self::DAY, $day['first']);
        $this->assertGreaterThan(1100, $day['meters']);
        $this->assertLessThan(1400, $day['meters']);
        $this->getJson('/api/local/trail/day?from='.(self::DAY - 86_400_000).'&to='.self::DAY)->assertOk()->assertJsonPath('data.path', []);
        $this->getJson('/api/local/trail/day?from=0&to='.self::DAY)->assertStatus(422);
    }

    public function test_recording_starts_stops_and_resumes_when_the_person_wanted_it(): void
    {
        $phone = $this->phone();
        $this->postJson('/api/local/trail/permission', ['all_the_time' => true])->assertOk();
        $this->assertSame([true], $phone->asked);

        $s = $this->postJson('/api/local/trail/start', ['title' => 'Kurekodi', 'text' => 'Inabaki kwenye simu hii.'])->assertOk()->json('data');
        $this->assertTrue($s['recording']);
        $this->assertSame(['trail', 60, 25, 150, 'Kurekodi'], [$phone->started[0]['id'], $phone->started[0]['i'], $phone->started[0]['d'], $phone->started[0]['a'], $phone->started[0]['title']]);

        $phone->tracking = false; // Android stopped it while the app was closed
        $this->postJson('/api/local/trail/wake')->assertOk()->assertJsonPath('data.recording', true);
        $this->assertCount(2, $phone->started);

        $this->postJson('/api/local/trail/stop')->assertOk()->assertJsonPath('data.recording', false);
        $this->postJson('/api/local/trail/wake')->assertOk()->assertJsonPath('data.recording', false);
        $this->assertCount(2, $phone->started, 'not resumed once the user stopped it');
    }

    public function test_it_does_not_resume_without_the_location_permission(): void
    {
        $phone = $this->phone(['foreground' => false]);
        $this->postJson('/api/local/trail/start')->assertOk();
        $phone->tracking = false;
        $this->postJson('/api/local/trail/wake')->assertOk()->assertJsonPath('data.recording', false);
        $this->assertSame(false, $this->getJson('/api/local/trail/status')->json('data.permissions.location'));
    }

    public function test_delete_the_trail_and_signing_out_leave_nothing(): void
    {
        $phone = $this->phone();
        $phone->buffer = array_slice($this->walk(), 0, 5);
        $this->postJson('/api/local/trail/start')->assertOk();
        $this->postJson('/api/local/trail/wake')->assertOk();
        $phone->buffer = array_slice($this->walk(), 5); // not read yet

        $s = $this->deleteJson('/api/local/trail')->assertOk()->json('data');
        $this->assertSame([0, 0, null], [$s['kept']['fixes'], $s['kept']['stops'], $s['last_run']]);
        $this->assertSame([], $phone->buffer, 'what was not read yet goes too');
        $this->assertTrue($phone->tracking, 'recording goes on');

        $phone->buffer = $this->walk();
        $this->postJson('/api/local/trail/forget')->assertOk();
        $this->assertSame([0, 0, false, []], [DB::table('trail_fixes')->count(), DB::table('trail_stops')->count(), $phone->tracking, $phone->buffer]);
        $this->postJson('/api/local/trail/wake')->assertOk()->assertJsonPath('data.recording', false);
    }

    public function test_the_log_counts_fixes_and_never_says_where(): void
    {
        $phone = $this->phone();
        $phone->buffer = $this->walk();
        $this->postJson('/api/local/trail/start')->assertOk();
        $this->postJson('/api/local/trail/wake')->assertOk();
        $this->deleteJson('/api/local/trail')->assertOk();

        $this->assertContains('location run: 10 fixes read, 8 kept, 1 imprecise, 1 while still, 2 stops', $this->log);
        foreach ($this->log as $line) {
            $this->assertDoesNotMatchRegularExpression('/\d+\.\d{3,}/', $line, "no coordinates: {$line}");
        }
    }

    public function test_settings_pages_are_location_or_the_app(): void
    {
        $this->phone();
        $this->postJson('/api/local/trail/open-settings', ['page' => 'location'])->assertOk()->assertJsonPath('data.opened', 'location');
        $this->postJson('/api/local/trail/open-settings', ['page' => 'wifi'])->assertStatus(422);
    }

    public function test_stops_need_the_time_and_stay_inside_the_radius(): void
    {
        $at = fn (int $min, float $dLat) => ['t' => $min * 60_000, 'lat' => -6.8 + $dLat, 'lng' => 39.28];
        $this->assertSame([], Stops::find([$at(0, 0), $at(2, 0.0001), $at(4, 0.002)], 100, 300_000), 'two minutes is not a stop');
        $this->assertCount(1, Stops::find([$at(0, 0), $at(30, 0.0005)], 100, 300_000), 'a silent half hour is');
        $this->assertSame([], Stops::find([$at(0, 0), $at(30, 0.002)], 100, 300_000), 'but not 220 m away');
        $this->assertEqualsWithDelta(111.2, Stops::meters(['lat' => 0, 'lng' => 0], ['lat' => 0.001, 'lng' => 0]), 0.2);
    }
}
