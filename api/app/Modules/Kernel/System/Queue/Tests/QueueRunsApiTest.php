<?php

namespace App\Modules\Kernel\System\Queue\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\Jobs\SaveActivityLog;
use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The Queue pages' API (platform tool): the run history as a list, a run by uuid, the 24 hour stats and Retry. */
class QueueRunsApiTest extends TestCase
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

    private function conn()
    {
        return DB::connection('logs_'.env('DB_DRIVER', 'sqlite'));
    }

    private function typeId(string $key): int
    {
        return (int) QueueJobTypesModel::query()->where('key', $key)->value('id');
    }

    /** A run in the live table (PENDING / RUNNING) or the archive (COMPLETED / FAILED). */
    private function makeRun(string $status, array $attributes = []): string
    {
        $uuid = $attributes['uuid'] ?? (string) Str::uuid();
        $table = in_array($status, ['PENDING', 'RUNNING'], true) ? 'queue_job_runs' : 'queue_job_logs';
        $this->conn()->table($table)->insert($attributes + [
            'uuid' => $uuid, 'status' => $status, 'queue' => 'default', 'channel' => 'default', 'queue_job_type_id' => $this->typeId('notification.send'),
            'attempts' => 1, 'queued_at' => now()->subMinutes(5), 'created_at' => now()->subMinutes(5)->getTimestamp(), 'updated_at' => time(),
        ]);

        return $uuid;
    }

    private function listRuns(array $body = []): array
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/queue-manager/runs', $body, $this->headers)->assertOk()->json('data');
    }

    private function uuids(array $body = []): array
    {
        return array_column($this->listRuns($body)['data'], 'uuid');
    }

    public function test_the_list_merges_live_and_finished_runs_in_the_list_contract_shape(): void
    {
        $pending = $this->makeRun('PENDING', ['queued_at' => now()->subMinutes(1), 'created_at' => now()->subMinutes(1)->getTimestamp()]);
        $done = $this->makeRun('COMPLETED', ['duration_ms' => 120, 'created_at' => now()->subMinutes(3)->getTimestamp()]);
        $failed = $this->makeRun('FAILED', ['queue_job_type_id' => $this->typeId('log.error'), 'error_message' => "Boom happened\nsecond line", 'error_trace' => '#0 trace', 'failed_at' => now()->subMinutes(4), 'request_id' => 'req-1', 'created_at' => now()->subMinutes(4)->getTimestamp()]);

        $body = $this->listRuns();

        $this->assertSame([$pending, $done, $failed], array_column($body['data'], 'uuid'), 'newest first');
        $this->assertSame(3, $body['meta']['total']);
        $this->assertSame(['search', 'status', 'job_type', 'queued_at'], array_column($body['filterFields'], 'key'));
        $row = $body['data'][2];
        $this->assertSame(['uuid', 'job_type_key', 'job_type_label', 'queue', 'channel', 'status', 'attempts', 'duration_ms', 'queued_at', 'started_at', 'completed_at', 'failed_at', 'error_message', 'request_id', 'can_retry', 'retried_by_uuid', 'page'], array_keys($row));
        $this->assertSame(['log.error', 'Save Error Log', 'FAILED', 'Boom happened', 'req-1'], [$row['job_type_key'], $row['job_type_label'], $row['status'], $row['error_message'], $row['request_id']]);
        $this->assertNotFalse(strtotime($row['queued_at']));
        $this->assertNotFalse(strtotime($row['failed_at']));
        $this->assertNull($row['started_at']);
        $this->assertArrayNotHasKey('error_trace', $row);
    }

    public function test_the_list_also_answers_a_get_with_bracketed_filters(): void
    {
        $failed = $this->makeRun('FAILED');
        $this->makeRun('COMPLETED');

        $this->app['auth']->forgetGuards();
        $json = $this->getJson('/api/queue-manager/runs?filters[status][operator]=eq&filters[status][value]=FAILED&params[per_page]=5', $this->headers)->assertOk();

        $this->assertSame([$failed], array_column($json->json('data.data'), 'uuid'));
        $this->assertSame(5, $json->json('data.meta.per_page'));
    }

    public function test_the_status_filter_picks_the_table_and_a_list_of_statuses_reads_both(): void
    {
        $pending = $this->makeRun('PENDING');
        $running = $this->makeRun('RUNNING', ['created_at' => now()->subMinutes(4)->getTimestamp()]);
        $done = $this->makeRun('COMPLETED', ['created_at' => now()->subMinutes(3)->getTimestamp()]);
        $failed = $this->makeRun('FAILED', ['created_at' => now()->subMinutes(2)->getTimestamp()]);
        $status = fn (string $operator, $value) => $this->uuids(['filters' => ['status' => ['operator' => $operator, 'value' => $value]]]);

        $this->assertSame([$pending], $status('eq', 'PENDING'));
        $this->assertSame([$running], $status('eq', 'RUNNING'));
        $this->assertSame([$done], $status('eq', 'COMPLETED'));
        $this->assertSame([$failed], $status('eq', 'FAILED'));
        $this->assertEqualsCanonicalizing([$running, $failed], $status('in', ['RUNNING', 'FAILED']));
        $this->assertEqualsCanonicalizing([$pending, $running, $done], $status('neq', 'FAILED'));
    }

    public function test_filters_by_job_type_search_and_queued_date(): void
    {
        $notify = $this->makeRun('COMPLETED');
        $logError = $this->makeRun('FAILED', ['queue_job_type_id' => $this->typeId('log.error'), 'error_message' => 'SMTP connection refused', 'created_at' => now()->subMinutes(4)->getTimestamp()]);
        $old = $this->makeRun('COMPLETED', ['queued_at' => now()->subDays(3), 'created_at' => now()->subDays(3)->getTimestamp()]);

        $this->assertSame([$logError], $this->uuids(['filters' => ['job_type' => ['operator' => 'eq', 'value' => 'log.error']]]));
        $this->assertSame([$logError], $this->uuids(['filters' => ['search' => ['operator' => 'contains', 'value' => 'SMTP']]]));
        $this->assertSame([$notify, $old], array_values(array_intersect($this->uuids(['filters' => ['search' => ['operator' => 'contains', 'value' => 'Send Notification']]]), [$notify, $old])), 'search over the job type label');
        $this->assertSame([$old], $this->uuids(['filters' => ['search' => ['operator' => 'contains', 'value' => substr($old, 0, 13)]]]), 'search over the uuid');
        $this->assertSame([$old], $this->uuids(['filters' => ['queued_at' => ['operator' => 'between', 'value' => [now()->subDays(4)->toDateString(), now()->subDays(2)->toDateString()]]]]));
        $this->assertNotContains($old, $this->uuids(['filters' => ['queued_at' => ['operator' => 'gte', 'value' => now()->subDay()->toDateString()]]]));
    }

    public function test_sort_and_pagination_work_across_both_tables(): void
    {
        $a = $this->makeRun('COMPLETED', ['duration_ms' => 300]);
        $b = $this->makeRun('PENDING', ['duration_ms' => 100]);
        $c = $this->makeRun('FAILED', ['duration_ms' => 200]);

        $this->assertSame([$b, $c, $a], $this->uuids(['params' => ['sort' => 'duration_ms', 'order' => 'asc']]));
        $page = $this->listRuns(['params' => ['sort' => 'duration_ms', 'order' => 'desc', 'per_page' => 2, 'page' => 2]]);
        $this->assertSame([$b], array_column($page['data'], 'uuid'));
        $this->assertSame([3, 2, 2], [$page['meta']['total'], $page['meta']['last_page'], $page['meta']['current_page']]);
    }

    public function test_a_run_is_viewed_by_uuid_even_when_both_tables_use_the_same_integer_id(): void
    {
        $live = $this->makeRun('RUNNING', ['id' => 7, 'payload' => json_encode(['to' => 'live'])]);
        $archived = $this->makeRun('FAILED', [
            'id' => 7, 'payload' => json_encode(['to' => 'archived', 'n' => 3]), 'error_message' => 'Full message', 'error_trace' => "#0 a\n#1 b",
            'dispatched_by_id' => UsersModel::DEVELOPER, 'raw_payload' => '{}',
        ]);
        $this->app['auth']->forgetGuards();

        $a = $this->getJson("/api/queue-manager/runs/{$archived}/view", $this->headers)->assertOk()->json('data');
        $this->assertSame([$archived, 'FAILED', 'archived', 'Full message', "#0 a\n#1 b"], [$a['uuid'], $a['status'], $a['payload']['to'], $a['error_message'], $a['error_trace']]);
        $this->assertSame(3, $a['payload']['n']);
        $this->assertSame(['uuid' => UsersModel::find(UsersModel::DEVELOPER)->uuid, 'name' => UsersModel::find(UsersModel::DEVELOPER)->name], $a['dispatched_by']);
        $this->assertTrue($a['can_retry']);

        $l = $this->getJson("/api/queue-manager/runs/{$live}/view", $this->headers)->assertOk()->json('data');
        $this->assertSame([$live, 'RUNNING', 'live', false, null], [$l['uuid'], $l['status'], $l['payload']['to'], $l['can_retry'], $l['dispatched_by']]);

        $this->getJson('/api/queue-manager/runs/'.Str::uuid().'/view', $this->headers)->assertNotFound();
        $this->getJson('/api/queue-manager/runs/7/view', $this->headers)->assertNotFound();
    }

    public function test_an_empty_payload_is_an_object_and_a_missing_one_null(): void
    {
        $empty = $this->makeRun('COMPLETED', ['payload' => json_encode([])]);
        $none = $this->makeRun('COMPLETED');
        $this->app['auth']->forgetGuards();

        $this->assertStringContainsString('"payload":{}', $this->getJson("/api/queue-manager/runs/{$empty}/view", $this->headers)->getContent());
        $this->assertNull($this->getJson("/api/queue-manager/runs/{$none}/view", $this->headers)->json('data.payload'));
    }

    public function test_the_stats_count_the_last_24_hours_correctly(): void
    {
        $day = now()->subDays(3);
        $this->makeRun('COMPLETED', ['duration_ms' => 100]);
        $this->makeRun('COMPLETED', ['duration_ms' => 300]);
        $this->makeRun('FAILED', ['queue_job_type_id' => $this->typeId('log.error')]);
        $this->makeRun('PENDING');
        $this->makeRun('COMPLETED', ['duration_ms' => 9000, 'queued_at' => $day, 'created_at' => $day->getTimestamp()]);
        $this->makeRun('FAILED', ['queued_at' => $day, 'created_at' => $day->getTimestamp()]);
        $this->app['auth']->forgetGuards();

        $stats = $this->getJson('/api/queue-manager/stats', $this->headers)->assertOk()->json('data');

        $this->assertSame(['PENDING' => 1, 'RUNNING' => 0, 'COMPLETED' => 3, 'FAILED' => 2], $stats['status_counts']);
        $this->assertSame(['PENDING' => 1, 'RUNNING' => 0, 'COMPLETED' => 2, 'FAILED' => 1], $stats['status_counts_24h']);
        $this->assertSame(6, $stats['total_runs']);
        $this->assertSame(200, $stats['avg_duration_ms'], 'the old 9000ms run is outside the window');
        $this->assertSame(QueueJobTypesModel::count(), $stats['total_types']);
        $byType = collect($stats['recent_by_type'])->keyBy('key');
        $this->assertSame(['total' => 3, 'completed' => 2, 'failed' => 0, 'running' => 0, 'pending' => 1], collect($byType['notification.send'])->only(['total', 'completed', 'failed', 'running', 'pending'])->all());
        $this->assertSame(1, $byType['log.error']['failed']);
        $this->assertSame(['status_counts', 'status_counts_24h', 'recent_by_type', 'avg_duration_ms', 'total_types', 'total_runs'], array_keys($stats));
    }

    /** A FAILED archived run of a real job, with the raw payload a retry rebuilds it from. */
    private function failedRun(array $attributes = []): string
    {
        $job = new SaveActivityLog(['request_id' => 'r', 'module' => 'X', 'action' => 'create', 'type' => 'SYS_LOG', 'message' => 'create']);

        return $this->makeRun('FAILED', $attributes + [
            'queue_job_type_id' => $this->typeId('log.activity'),
            'raw_payload' => json_encode(['data' => ['command' => serialize($job)]]),
        ]);
    }

    public function test_retry_dispatches_a_new_run_marks_the_failed_one_and_refuses_a_second_retry(): void
    {
        Queue::fake();
        $failed = $this->failedRun();
        $this->app['auth']->forgetGuards();

        $json = $this->postJson("/api/queue-manager/runs/{$failed}/retry", [], $this->headers)->assertOk();

        $new = $json->json('data.uuid');
        $this->assertTrue(Str::isUuid($new));
        $this->assertNotSame($failed, $new);
        $this->assertSame(['PENDING', $failed], [$json->json('data.status'), $json->json('data.retry_of')]);
        Queue::assertPushed(SaveActivityLog::class, fn (SaveActivityLog $job) => $job->trackingUuid === $new && $job->dispatchedById === (int) UsersModel::DEVELOPER);
        $this->assertSame($new, $this->conn()->table('queue_job_logs')->where('uuid', $failed)->value('retried_by_uuid'));

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/queue-manager/runs/{$failed}/retry", [], $this->headers)->assertStatus(409);
        Queue::assertPushed(SaveActivityLog::class, 1);

        $this->app['auth']->forgetGuards();
        $view = $this->getJson("/api/queue-manager/runs/{$failed}/view", $this->headers)->json('data');
        $this->assertSame([false, $new], [$view['can_retry'], $view['retried_by_uuid']]);
    }

    public function test_retry_refuses_what_is_not_a_retryable_failed_run(): void
    {
        Queue::fake();
        $completed = $this->makeRun('COMPLETED', ['raw_payload' => '{}']);
        $pending = $this->makeRun('PENDING');
        $noPayload = $this->makeRun('FAILED');
        $inactive = $this->failedRun();
        $this->conn()->table('queue_job_logs')->where('uuid', $inactive)->update(['queue_job_type_id' => $this->typeId('log.error')]);
        QueueJobTypesModel::query()->where('key', 'log.error')->update(['is_active' => false]);
        $retry = function (string $uuid) {
            $this->app['auth']->forgetGuards();

            return $this->postJson("/api/queue-manager/runs/{$uuid}/retry", [], $this->headers);
        };

        $retry($completed)->assertStatus(422);
        $retry($pending)->assertStatus(422);
        $retry($noPayload)->assertStatus(422);
        $retry($inactive)->assertStatus(422);
        $retry((string) Str::uuid())->assertNotFound();
        $retry('1')->assertNotFound();
        Queue::assertNotPushed(SaveActivityLog::class);
        $this->assertNull($this->conn()->table('queue_job_logs')->where('uuid', $inactive)->value('retried_by_uuid'));
    }

    public function test_a_failed_run_with_an_inactive_type_or_no_payload_cannot_be_retried_in_the_list(): void
    {
        $retryable = $this->failedRun();
        $noPayload = $this->makeRun('FAILED');
        $rows = collect($this->listRuns(['filters' => ['status' => ['operator' => 'eq', 'value' => 'FAILED']]])['data'])->keyBy('uuid');

        $this->assertTrue($rows[$retryable]['can_retry']);
        $this->assertFalse($rows[$noPayload]['can_retry']);
    }
}
