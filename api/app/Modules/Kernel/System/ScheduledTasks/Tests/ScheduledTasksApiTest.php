<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Modules\Kernel\System\ScheduledTasks\Services\CronDescription;
use App\Modules\Kernel\System\ScheduledTasks\Services\PhpCacheHealth;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Carbon;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The Scheduled Tasks pages' API (platform tool): runs as a list, a run, the upcoming board and the scheduler's health. */
class ScheduledTasksApiTest extends TestCase
{
    use WorksInOrganizations;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $developer = UsersModel::find(UsersModel::DEVELOPER);
        $home = CurrentOrganization::instance()->outside(fn () => LocationsModel::withoutGlobalScopes()->find(
            UserLocationsModel::withoutGlobalScopes()->where('user_id', $developer->id)->where('is_primary', true)->value('location_id')
        ));
        $this->headers = $this->asUserIn($developer, $home);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function runOf(string $key, string $status, ?Carbon $startedAt = null, array $attributes = []): ScheduledTaskRunsModel
    {
        return ScheduledTaskRunsModel::create($attributes + [
            'task_key' => $key, 'task_type' => str_starts_with($key, 'announcement:') ? 'announcement' : 'command', 'cron_expression' => '* * * * *',
            'status' => $status, 'started_at' => $startedAt ?? now()->subMinute(), 'completed_at' => $status === 'running' ? null : ($startedAt ?? now()->subMinute())->copy()->addSecond(),
            'duration_ms' => $status === 'running' ? null : 900, 'created_at' => $startedAt ?? now()->subMinute(),
        ]);
    }

    private function get_(string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson($url, $this->headers);
    }

    private function post_(string $url, array $body)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson($url, $body, $this->headers);
    }

    public function test_the_runs_list_follows_the_list_contract(): void
    {
        $first = $this->runOf('command:drafts:prune', 'completed', now()->subMinutes(3));
        $second = $this->runOf('command:announcements:dispatch-due', 'failed', now()->subMinutes(2), ['error_message' => "No database connection\n#0 trace", 'output' => 'partial']);

        $data = $this->post_('/api/scheduled-tasks/runs', [])->assertOk()->json('data');

        $this->assertSame([$second->id, $first->id], array_column($data['data'], 'id'), 'newest first');
        $this->assertSame(['search', 'status', 'task_type', 'task_key', 'started_at'], array_column($data['filterFields'], 'key'));
        $this->assertSame(2, $data['meta']['total']);
        $row = $data['data'][0];
        $this->assertSame(['id', 'task_key', 'task_type', 'name', 'cron_expression', 'schedule', 'status', 'started_at', 'completed_at', 'duration_ms', 'error_message', 'has_output'], array_keys($row));
        $this->assertSame(['announcements:dispatch-due', 'Every minute', 'failed', 'No database connection', true, 900], [$row['name'], $row['schedule'], $row['status'], $row['error_message'], $row['has_output'], $row['duration_ms']]);
        $this->assertNotFalse(strtotime($row['started_at']));
    }

    public function test_the_runs_list_filters_searches_and_sorts(): void
    {
        // at midday, so runs from minutes ago are today's whenever the suite runs (just after midnight they were yesterday's)
        $this->travelTo(now()->setTime(12, 0));
        $a = $this->runOf('command:drafts:prune', 'completed', now()->subDays(2), ['duration_ms' => 50]);
        $b = $this->runOf('command:announcements:dispatch-due', 'failed', now()->subMinutes(2), ['error_message' => 'Timeout talking to Redis', 'duration_ms' => 700]);
        $announcement = $this->modelOf('Announcements')::factory()->create(['title' => 'Weekly digest', 'recipients' => [['type' => 'user', 'id' => UsersModel::DEVELOPER]]]);
        $c = $this->runOf("announcement:{$announcement->uuid}", 'running', now()->subMinute(), ['reference_id' => $announcement->id, 'duration_ms' => null]);
        $ids = fn (array $body) => array_column($this->post_('/api/scheduled-tasks/runs', $body)->assertOk()->json('data.data'), 'id');
        $filter = fn (string $key, string $operator, $value) => ['filters' => [$key => ['operator' => $operator, 'value' => $value]]];

        $this->assertSame([$b->id], $ids($filter('status', 'eq', 'failed')));
        $this->assertSame([$c->id], $ids($filter('task_type', 'eq', 'announcement')));
        $this->assertSame([$a->id], $ids($filter('task_key', 'contains', 'drafts')));
        $this->assertSame([$b->id], $ids($filter('search', 'contains', 'Redis')));
        $this->assertSame([$a->id], $ids($filter('started_at', 'between', [now()->subDays(3)->toDateString(), now()->subDay()->toDateString()])));
        $this->assertSame([$c->id, $a->id, $b->id], $ids(['params' => ['sort' => 'duration_ms', 'order' => 'asc']]), 'nulls sort first on SQLite and MySQL');
        $this->needsModule('Announcements'); // an announcement's run is named by its title
        $this->assertSame('Weekly digest', $this->post_('/api/scheduled-tasks/runs', $filter('task_type', 'eq', 'announcement'))->json('data.data.0.name'));
    }

    public function test_the_runs_list_answers_a_get_with_bracketed_filters(): void
    {
        $failed = $this->runOf('command:drafts:prune', 'failed');
        $this->runOf('command:drafts:prune', 'completed');

        $this->assertSame([$failed->id], array_column($this->get_('/api/scheduled-tasks/runs?filters[status][operator]=eq&filters[status][value]=failed')->assertOk()->json('data.data'), 'id'));
    }

    public function test_a_run_is_viewed_with_its_output_and_full_error(): void
    {
        $run = $this->runOf('command:geoip:update', 'failed', null, ['error_message' => "Download failed\n#0 trace line", 'output' => "line 1\nline 2"]);

        $data = $this->get_("/api/scheduled-tasks/runs/{$run->id}/view")->assertOk()->json('data');

        $this->assertSame(["Download failed\n#0 trace line", "line 1\nline 2", 'geoip:update'], [$data['error_message'], $data['output'], $data['name']]);
        $this->assertSame('Download failed', $this->get_('/api/scheduled-tasks/runs')->json('data.data.0.error_message'));
        $this->get_('/api/scheduled-tasks/runs/999999/view')->assertNotFound();
    }

    public function test_health_is_stale_when_the_scheduler_has_never_run(): void
    {
        $this->needsModule('Announcements'); // its scheduled task is the example
        $data = $this->get_('/api/scheduled-tasks/health')->assertOk()->json('data');

        $this->assertTrue($data['stale']);
        $this->assertNull($data['last_run_at']);
        $this->assertNull($data['minutes_since']);
        $this->assertSame(120, $data['threshold_seconds']);
        $this->assertContains('command:announcements:dispatch-due', array_column($data['every_minute_tasks'], 'task_key'));
        $this->assertNotContains('command:drafts:prune', array_column($data['every_minute_tasks'], 'task_key'), 'daily tasks do not prove a running scheduler');
    }

    public function test_health_is_fine_after_a_recent_run_and_stale_after_two_minutes_without_one(): void
    {
        $this->needsModule('Announcements'); // its scheduled task is the example
        Carbon::setTestNow('2026-10-13 12:00:00');
        $this->runOf('command:announcements:dispatch-due', 'completed', now()->subSeconds(45));

        $fresh = $this->get_('/api/scheduled-tasks/health')->json('data');
        $this->assertFalse($fresh['stale']);
        $this->assertSame(0, $fresh['minutes_since']);
        $this->assertNotNull($fresh['last_run_at']);
        $row = collect($fresh['every_minute_tasks'])->firstWhere('task_key', 'command:announcements:dispatch-due');
        $this->assertNotNull($row['last_run_at']);

        Carbon::setTestNow('2026-10-13 12:02:00'); // 165 s since the run
        $this->assertTrue($this->get_('/api/scheduled-tasks/health')->json('data.stale'));
        Carbon::setTestNow('2026-10-13 12:01:15'); // 120 s exactly: not past the threshold yet
        $this->assertFalse($this->get_('/api/scheduled-tasks/health')->json('data.stale'));

        Carbon::setTestNow('2026-10-13 12:07:00');
        $stale = $this->get_('/api/scheduled-tasks/health')->json('data');
        $this->assertSame([true, 7], [$stale['stale'], $stale['minutes_since']]);
    }

    public function test_health_warns_when_php_has_no_room_left_for_the_apps_code(): void
    {
        $server = fn (?array $status) => $this->app->instance(PhpCacheHealth::class, new class($status) extends PhpCacheHealth
        {
            public function __construct(private ?array $status) {}

            protected function status(): ?array
            {
                return $this->status;
            }
        });
        $status = fn (bool $full, int $mb, int $keys) => ['opcache_enabled' => true, 'cache_full' => $full, 'memory_usage' => ['used_memory' => $mb * 1048576, 'free_memory' => 0, 'wasted_memory' => 0], 'opcache_statistics' => ['num_cached_scripts' => 9000, 'max_cached_keys' => $keys]];
        $cache = fn () => $this->get_('/api/scheduled-tasks/health')->assertOk()->json('data.php_cache');

        $server($status(true, 128, 16229));
        $this->assertSame(['full' => true, 'memory_mb' => 128, 'files' => 9000, 'max_files' => 16229, 'settings' => "opcache.memory_consumption=256\nopcache.interned_strings_buffer=32\nopcache.max_accelerated_files=32458"], $cache());
        $server($status(true, 256, 32531));
        $this->assertStringContainsString('opcache.memory_consumption=512', $cache()['settings'], 'never what is already too small');
        $server($status(false, 128, 16229));
        $this->assertFalse($cache()['full']);
        $server(null);
        $this->assertNull($cache(), 'a server that does not tell');
    }

    public function test_upcoming_describes_the_schedule_and_reports_the_last_run(): void
    {
        $this->needsModule('Announcements'); // its scheduled task is the example
        $this->runOf('command:drafts:prune', 'failed', now()->subHour(), ['cron_expression' => '0 0 * * *']);
        $this->runOf('command:drafts:prune', 'completed', now()->subMinutes(10), ['cron_expression' => '0 0 * * *']);
        $owner = $this->makeUserIn($this->makeOrganization('Kaskazini'), 'owner');
        $this->modelOf('Announcements')::factory()->create([
            'title' => 'Monday digest', 'status' => 'scheduled', 'is_recurring' => true, 'cron_expression' => '30 8 * * 1',
            'next_run_at' => now()->addDay(), 'created_by_id' => $owner->id, 'recipients' => [['type' => 'user', 'id' => $owner->id]],
        ]);
        $this->modelOf('Announcements')::factory()->create([
            'title' => 'One off', 'status' => 'scheduled', 'is_recurring' => false, 'cron_expression' => null,
            'next_run_at' => now()->addDays(2), 'created_by_id' => $owner->id, 'recipients' => [['type' => 'user', 'id' => $owner->id]],
        ]);

        $items = collect($this->get_('/api/scheduled-tasks/upcoming')->assertOk()->json('data.data'))->keyBy('task_key');

        $drafts = $items['command:drafts:prune'];
        $this->assertSame(['Daily at 00:00', '0 0 * * *', 'completed', 900], [$drafts['description'], $drafts['cron_expression'], $drafts['last_run']['status'], $drafts['last_run']['duration_ms']]);
        $this->assertNotFalse(strtotime($drafts['last_run']['started_at']));
        $this->assertNotFalse(strtotime($drafts['next_run_at']));
        $this->assertSame('Every minute', $items['command:announcements:dispatch-due']['description']);
        $this->assertNull($items['command:announcements:dispatch-due']['last_run']);
        $this->assertSame('Monthly on day 1 at 00:00', $items['command:geoip:update']['description']);

        $announcement = $items->first(fn ($item) => $item['label'] === 'Monday digest');
        $this->assertSame(['Weekly on Monday at 08:30', 'Kaskazini', $owner->name, true], [$announcement['description'], $announcement['organization'], $announcement['created_by'], $announcement['is_recurring']]);
        $this->assertSame('Once', $items->first(fn ($item) => $item['label'] === 'One off')['description']);
        $times = array_column(array_values($items->all()), 'next_run_at');
        $sorted = $times;
        sort($sorted);
        $this->assertSame($sorted, $times, 'soonest first');
    }

    public function test_cron_expressions_in_words(): void
    {
        foreach ([
            ['* * * * *', 'Every minute'], ['*/5 * * * *', 'Every 5 minutes'], ['0 * * * *', 'Hourly'], ['15 * * * *', 'Hourly, at minute 15'],
            ['0 2 * * *', 'Daily at 02:00'], ['30 8 * * 0', 'Weekly on Sunday at 08:30'], ['30 8 * * 7', 'Weekly on Sunday at 08:30'], ['0 9 * * 5', 'Weekly on Friday at 09:00'],
            ['0 0 1 * *', 'Monthly on day 1 at 00:00'], ['0 0 1 6 *', '0 0 1 6 *'], ['1,2 * * * *', '1,2 * * * *'], ['nonsense', 'nonsense'],
        ] as [$expression, $words]) {
            $this->assertSame($words, CronDescription::describe($expression), $expression);
        }
        $this->assertSame('Once', CronDescription::describe(null, false));
        $this->assertSame('', CronDescription::describe(null));
    }
}
