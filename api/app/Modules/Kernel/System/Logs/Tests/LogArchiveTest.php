<?php

namespace App\Modules\Kernel\System\Logs\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Logs\LogArchivesModel;
use App\Modules\Kernel\System\Logs\LoginHistoryModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\AppLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Old logs move to monthly files and can be loaded back; who changed what stays; nothing is lost when a file cannot be kept. */
class LogArchiveTest extends TestCase
{
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-16 10:00:00'); // 90 days ago is 17 September: August is whole, September is not
    }

    private function request(string $at, string $id): RequestLogsModel
    {
        return RequestLogsModel::create([
            'request_id' => $id, 'url' => 'https://x.test/api/tasks', 'method' => 'GET', 'headers' => json_encode(['accept' => ['a/b']]), 'ip_address' => '10.0.0.1',
            'user_agent' => 'PHPUnit', 'response_status' => 404, 'response_body' => 'Hakuna "kitu" – é', 'duration' => 12, 'created_at' => $at, 'updated_at' => $at,
        ])->fresh();
    }

    private function change(string $at): ActivityLogsModel
    {
        return ActivityLogsModel::create([
            'request_id' => 'r', 'module' => 'TasksModel', 'action' => 'update', 'type' => 'SYS_LOG', 'message' => 'update', 'user_id' => UsersModel::DEVELOPER,
            'old_data' => json_encode(['id' => 7, 'price' => 10]), 'new_data' => json_encode(['id' => 7, 'price' => 12]), 'created_at' => $at, 'updated_at' => $at,
        ])->fresh();
    }

    public function test_old_entries_move_to_a_monthly_file_and_a_month_can_be_loaded_back(): void
    {
        $old = $this->request('2026-08-31 23:59:59', 'req-old-1');
        $older = $this->request('2026-07-02 08:00:00', 'req-old-2');
        $recent = $this->request('2026-09-01 00:00:00', 'req-recent');
        $login = LoginHistoryModel::create(['user_id' => 2, 'ip_address' => '10.0.0.1', 'created_at' => '2026-08-03 08:00:00', 'updated_at' => '2026-08-03 08:00:00'])->fresh();
        $error = ErrorLogsModel::create(['request_id' => 'req-old-1', 'module' => 'Tasks', 'action' => 'list', 'message' => 'Broken', 'stack_trace' => '#0', 'context' => ['code' => 1], 'created_at' => '2026-08-03 08:00:00', 'updated_at' => '2026-08-03 08:00:00'])->fresh();
        $technical = ActivityLogsModel::create(['request_id' => 'console', 'module' => 'Tasks', 'action' => 'export.done', 'type' => AppLog::TYPE, 'message' => 'Exported', 'new_data' => json_encode(['level' => 'info']), 'created_at' => '2026-08-03 08:00:00', 'updated_at' => '2026-08-03 08:00:00'])->fresh();
        $change = $this->change('2025-01-05 08:00:00');
        $before = (array) $old->getRawOriginal();

        $this->artisan('logs:archive')->assertSuccessful();

        $this->assertSame([$recent->uuid], RequestLogsModel::query()->whereIn('request_id', ['req-old-1', 'req-old-2', 'req-recent'])->pluck('uuid')->all());
        $this->assertFalse(LoginHistoryModel::query()->where('uuid', $login->uuid)->exists());
        $this->assertFalse(ErrorLogsModel::query()->where('uuid', $error->uuid)->exists());
        $this->assertFalse(ActivityLogsModel::query()->where('uuid', $technical->uuid)->exists());
        $this->assertSame('7', ActivityLogsModel::query()->where('uuid', $change->uuid)->sole()->record_id, 'who changed what stays, and names its record');
        $this->assertSame(['app 2026-08', 'errors 2026-08', 'requests 2026-07', 'requests 2026-08', 'sign_ins 2026-08'], LogArchivesModel::query()->get()->map(fn ($a) => "{$a->log} {$a->month}")->sort()->values()->all());

        // the developer lists and downloads it; nobody else does
        $developer = UsersModel::find(UsersModel::DEVELOPER);
        $home = CurrentOrganization::instance()->outside(fn () => LocationsModel::withoutGlobalScopes()->find(
            UserLocationsModel::withoutGlobalScopes()->where('user_id', $developer->id)->where('is_primary', true)->value('location_id')));
        $headers = $this->asUserIn($developer, $home);
        $rows = $this->postJson('/api/logs/archives/list', ['params' => ['sort' => 'month', 'order' => 'desc'], 'filters' => ['log' => ['operator' => 'eq', 'value' => 'requests']]], $headers)->assertOk()->json('data.data');
        $this->assertSame(['2026-08', '2026-07'], array_column($rows, 'month'));
        $this->assertArrayNotHasKey('path', $rows[0]);
        $file = $this->get("/api/logs/archives/{$rows[0]['uuid']}/download", $headers)->assertOk()->assertDownload('requests-2026-08.jsonl.gz')->streamedContent();
        $this->assertSame($before, json_decode(gzdecode($file), true));

        // loaded back as it was, kept for 30 days, then out again without a second file
        $this->artisan('logs:restore', ['month' => '2026-08', '--log' => 'requests'])->assertSuccessful();
        $this->artisan('logs:restore', ['month' => '2026-08', '--log' => 'requests'])->assertSuccessful(); // twice changes nothing
        $back = (array) RequestLogsModel::query()->where('request_id', 'req-old-1')->sole()->getRawOriginal();
        $this->assertEquals(array_diff_key($before, ['id' => 1]), array_diff_key($back, ['id' => 1]));
        Carbon::setTestNow('2026-12-17 01:30:00');
        $this->artisan('logs:archive')->assertSuccessful();
        $this->assertTrue(RequestLogsModel::query()->where('request_id', 'req-old-1')->exists());
        Carbon::setTestNow('2027-01-16 01:30:00');
        $this->artisan('logs:archive')->assertSuccessful();
        $this->assertFalse(RequestLogsModel::query()->where('request_id', 'req-old-1')->exists());
        $this->assertSame(1, LogArchivesModel::query()->where(['log' => 'requests', 'month' => '2026-08'])->count());
        $this->assertTrue(ActivityLogsModel::query()->where('uuid', $change->uuid)->exists());
        $this->assertTrue(LogArchivesModel::query()->whereNotNull('uuid')->get()->every(fn ($a) => Storage::disk('local')->exists($a->path)));
        $this->assertNotEmpty($older->uuid);
    }

    public function test_finished_jobs_and_scheduled_runs_move_to_monthly_files_and_load_back(): void
    {
        $logs = DB::connection((new LogArchivesModel)->getConnectionName());
        // the job history keeps Unix seconds, as Laravel's queue does
        $job = fn (string $at, string $status) => $logs->table('queue_job_logs')->insertGetId([
            'uuid' => (string) Str::uuid(), 'queue' => 'default', 'status' => $status, 'payload' => json_encode(['job' => 'ExportJob']),
            'error_message' => $status === 'FAILED' ? 'Timed out' : null, 'created_at' => Carbon::parse($at)->getTimestamp(), 'updated_at' => Carbon::parse($at)->getTimestamp(),
        ]);
        $oldDone = $job('2026-08-31 23:59:59', 'COMPLETED');
        $oldFailed = $job('2026-08-02 08:00:00', 'FAILED');
        $recentJob = $job('2026-09-01 00:00:00', 'COMPLETED');
        $run = fn (string $at) => ScheduledTaskRunsModel::create(['task_key' => 'trash:purge', 'status' => 'completed', 'started_at' => $at, 'created_at' => $at, 'updated_at' => $at])->fresh();
        $oldRun = $run('2026-08-15 02:00:00');
        $recentRun = $run('2026-09-15 02:00:00');
        $before = (array) $logs->table('queue_job_logs')->find($oldFailed);

        $this->artisan('logs:archive')->assertSuccessful();

        $this->assertSame([$recentJob], $logs->table('queue_job_logs')->pluck('id')->all(), 'finished jobs over 90 days old move; September stays');
        $this->assertSame([$recentRun->uuid], ScheduledTaskRunsModel::query()->pluck('uuid')->all());
        $this->assertSame(['jobs 2026-08 2', 'scheduled 2026-08 1'], LogArchivesModel::query()->whereIn('log', ['jobs', 'scheduled'])->get()->map(fn ($a) => "{$a->log} {$a->month} {$a->rows}")->sort()->values()->all());

        $this->artisan('logs:restore', ['month' => '2026-08', '--log' => 'jobs'])->assertSuccessful();
        $back = (array) $logs->table('queue_job_logs')->where('uuid', $before['uuid'])->sole();
        $this->assertSame(array_diff_key($before, ['id' => 0]), array_diff_key($back, ['id' => 0]), 'a failed job comes back as it was, so it can be retried');
        $this->artisan('logs:restore', ['month' => '2026-08', '--log' => 'scheduled'])->assertSuccessful();
        $this->assertTrue(ScheduledTaskRunsModel::query()->where('uuid', $oldRun->uuid)->exists());
        $this->assertNotNull($oldDone);
    }

    public function test_entries_stay_in_the_database_when_their_file_cannot_be_kept(): void
    {
        $this->request('2026-08-31 10:00:00', 'req-stays');

        // the storage refuses the file
        config(['filesystems.log_archive_disk' => 'full', 'filesystems.disks.full' => ['driver' => 'local', 'root' => '/proc/nowhere', 'throw' => false]]);
        $this->artisan('logs:archive')->assertFailed();
        $this->assertTrue(RequestLogsModel::query()->where('request_id', 'req-stays')->exists());
        $this->assertSame(0, LogArchivesModel::query()->count());

        // a public disk is refused
        config(['filesystems.log_archive_disk' => 'public']);
        $this->artisan('logs:archive')->assertFailed();
        $this->assertTrue(RequestLogsModel::query()->where('request_id', 'req-stays')->exists());

        // a month loaded back whose file was damaged meanwhile stays too
        config(['filesystems.log_archive_disk' => null]);
        $this->artisan('logs:archive')->assertSuccessful();
        $this->artisan('logs:restore', ['month' => '2026-08'])->assertSuccessful();
        Storage::disk('local')->put(LogArchivesModel::query()->sole()->path, 'damaged');
        Carbon::setTestNow('2027-01-20 01:30:00');
        $this->artisan('logs:archive')->assertFailed();
        $this->assertTrue(RequestLogsModel::query()->where('request_id', 'req-stays')->exists());
    }
}
