<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Core\Work\Reports\ReportViewsModel;
use App\Modules\Core\Work\Reports\Services\ReportRowsService;
use App\Modules\Core\Work\Reports\Services\ReportViewExportService;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Reports\ReportDefinitions;
use App\Platform\Support\AppLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The rest of the report viewer: Group (subtotals by the server, paged by group, a group's rows), the chart
 * builder's figures, saved views (mine or shared, one default) and exports of the view as a background run:
 * Excel, CSV and PDF over every matching row, with the run's page, Run again and Cancel.
 */
class ReportViewerBuilderTest extends ReportsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        AppLog::reset();
        MediaModel::query()->forceDelete();
        foreach ([
            ['original_name' => 'river.png', 'extension' => 'png', 'mime_type' => 'image/png', 'size' => 300, 'created_at' => '2026-10-05 09:00:00'],
            ['original_name' => 'hill.jpg', 'extension' => 'jpg', 'mime_type' => 'image/jpeg', 'size' => 100, 'created_at' => '2026-10-05 15:00:00'],
            ['original_name' => 'price list.pdf', 'extension' => 'pdf', 'mime_type' => 'application/pdf', 'size' => 1000, 'created_at' => '2026-10-20 10:00:00'],
            ['original_name' => 'tasks.csv', 'extension' => 'csv', 'mime_type' => 'text/csv', 'size' => 50, 'created_at' => '2026-11-02 11:00:00'],
        ] as $file) {
            MediaModel::factory()->create($file);
        }
    }

    private function api(string $path = '', array $query = []): array
    {
        return $this->getJson('/api/reports/view/files'.($path === '' ? '' : '/'.$path).'?'.http_build_query($query))->assertOk()->json('data');
    }

    /** Another user of the organization who may open the report (and nothing about the developer's own views). */
    private function actingAsReader(): UsersModel
    {
        $ids = PermissionsModel::query()->whereIn('name', ['Reports.list', 'Reports.view', 'Media.list'])->pluck('name')->all();
        $role = RolesModel::factory()->create(['permissions' => $ids]);
        $user = UsersModel::factory()->create();
        UserLocationsModel::create(['user_id' => $user->id, 'location_id' => 1, 'is_primary' => true, 'role_id' => $role->id, 'roles' => [], 'created_by_id' => (int) UsersModel::DEVELOPER]);
        Sanctum::actingAs($user->fresh());

        return $user;
    }

    public function test_groups_carry_their_count_and_the_servers_subtotals(): void
    {
        $agg = $this->api('aggregate', ['group' => 'kind', 'aggs' => ['size' => 'sum']]);

        $this->assertSame('kind', $agg['groups']['field']);
        $this->assertSame(3, $agg['groups']['meta']['total']);
        // Largest group first; each with its rows and the subtotal of every row in it.
        $this->assertSame(['value' => 'Image', 'rows' => 2, 'totals' => ['size' => ['agg' => 'sum', 'value' => 400]]], $agg['groups']['data'][0]);
        $this->assertEquals(['PDF' => 1000, 'Sheet' => 50], collect($agg['groups']['data'])->slice(1)->pluck('totals.size.value', 'value')->all());
    }

    public function test_a_date_groups_by_its_day_newest_first_and_groups_page(): void
    {
        $agg = $this->api('aggregate', ['group' => 'uploaded_at', 'params' => ['per_page' => 2, 'page' => 1]]);

        $this->assertSame(['2026-11-02', '2026-10-20'], array_column($agg['groups']['data'], 'value'));
        $this->assertSame(['total' => 3, 'page' => 1, 'per_page' => 2, 'last_page' => 2], $agg['groups']['meta']);
    }

    public function test_the_group_dialog_counts_the_groups_each_field_makes(): void
    {
        $agg = $this->api('aggregate', ['group_counts' => 1, 'filters' => ['kind' => ['operator' => 'in', 'value' => ['Image']]]]);

        $this->assertSame(['kind' => 1, 'extension' => 2, 'uploaded_by' => 1, 'uploaded_at' => 1], $agg['group_counts']);
    }

    public function test_a_groups_rows_come_together_in_the_views_sort(): void
    {
        $rows = $this->api('rows', ['group' => 'uploaded_at', 'group_values' => ['2026-10-05'], 'params' => ['sort' => 'size', 'order' => 'desc', 'paginate' => 'false']]);

        $this->assertSame(['river.png', 'hill.jpg'], array_column($rows['data'], 'name'));
    }

    public function test_only_a_groupable_field_groups(): void
    {
        $this->getJson('/api/reports/view/files/aggregate?'.http_build_query(['group' => 'size']))->assertStatus(422);
    }

    public function test_the_chart_reads_every_matching_row_largest_first_and_top_n(): void
    {
        $chart = $this->api('chart', ['x' => 'kind', 'ys' => [['key' => 'size', 'agg' => 'sum']], 'top' => 2]);

        $this->assertSame(['PDF', 'Image'], $chart['categories']);
        $this->assertEquals([1000, 400], $chart['series'][0]['data']);
        $this->assertSame(['key' => 'size', 'agg' => 'sum', 'name' => null], array_diff_key($chart['series'][0], ['data' => 1]));
    }

    public function test_a_date_axis_buckets_by_month_in_order_and_a_series_splits_it(): void
    {
        $chart = $this->api('chart', ['x' => 'uploaded_at', 'bucket' => 'month', 'ys' => [['key' => 'size', 'agg' => 'count']], 'series' => 'kind']);

        $this->assertSame(['2026-10', '2026-11'], $chart['categories']);
        $byKind = collect($chart['series'])->pluck('data', 'name')->all();
        $this->assertEquals([2, 0], $byKind['Image']);
        $this->assertEquals([0, 1], $byKind['Sheet']);
    }

    public function test_weeks_start_on_monday_and_averages_combine_across_days(): void
    {
        $this->assertSame('2026-11-09', app(ReportRowsService::class)->bucket('2026-11-15 10:00:00', 'week'));

        $chart = $this->api('chart', ['x' => 'uploaded_at', 'bucket' => 'month', 'ys' => [['key' => 'size', 'agg' => 'avg'], ['key' => 'size', 'agg' => 'max']]]);
        $this->assertEquals([round((300 + 100 + 1000) / 3, 2), 50], $chart['series'][0]['data']);
        $this->assertEquals([1000, 50], $chart['series'][1]['data']);
    }

    public function test_the_chart_refuses_a_measure_that_is_not_a_number(): void
    {
        $this->getJson('/api/reports/view/files/chart?'.http_build_query(['x' => 'kind', 'ys' => [['key' => 'name', 'agg' => 'sum']]]))->assertStatus(422);
    }

    private function state(array $over = []): array
    {
        return array_merge([
            'cols' => ['name', 'kind', 'size'], 'pinned' => ['name'], 'aggs' => ['size' => 'sum'], 'group' => 'kind', 'folded' => true,
            'strip' => true, 'footer' => true, 'filters' => ['kind' => ['operator' => 'in', 'value' => ['Image']]], 'sort' => 'size', 'order' => 'desc', 'all' => true, 'show_chart' => false,
            'chart' => ['type' => 'bar', 'x' => 'kind', 'bucket' => 'month', 'ys' => [['key' => 'size', 'agg' => 'sum']], 'series' => '', 'top' => 5, 'labels' => true],
        ], $over);
    }

    public function test_a_user_saves_views_and_one_is_their_default(): void
    {
        $a = $this->postJson('/api/reports/view/files/views', ['name' => 'Images', 'is_default' => true, 'state' => $this->state()])->assertCreated()->json('data');
        $this->assertTrue($a['mine']);
        $this->assertSame('kind', $a['state']['group']);
        $this->assertTrue($a['state']['all']);
        $this->assertFalse($a['state']['show_chart']);

        $b = $this->postJson('/api/reports/view/files/views', ['name' => 'Big files', 'is_default' => true, 'shared' => true, 'state' => $this->state(['group' => ''])])->assertCreated()->json('data');

        $views = collect($this->api()['views'])->keyBy('name');
        $this->assertFalse($views['Images']['is_default']);
        $this->assertTrue($views['Big files']['is_default']);

        $this->putJson("/api/reports/view/files/views/{$b['uuid']}", ['name' => 'Biggest files', 'shared' => true, 'state' => $this->state()])->assertOk()->assertJsonPath('data.name', 'Biggest files');
        $this->deleteJson("/api/reports/view/files/views/{$a['uuid']}")->assertOk();
        $this->assertSame(['Biggest files'], array_column($this->api()['views'], 'name'));
    }

    public function test_a_view_holds_only_what_the_report_has(): void
    {
        $this->postJson('/api/reports/view/files/views', ['name' => 'Bad', 'state' => $this->state(['cols' => ['file_path']])])->assertStatus(422);
        $this->postJson('/api/reports/view/files/views', ['name' => 'Bad', 'state' => $this->state(['group' => 'size'])])->assertStatus(422);
        $this->postJson('/api/reports/view/files/views', ['name' => 'Bad', 'state' => $this->state(['aggs' => ['name' => 'sum']])])->assertStatus(422);
        $this->postJson('/api/reports/view/files/views', ['name' => 'Bad', 'state' => $this->state(['chart' => ['type' => 'pie', 'x' => 'kind', 'ys' => [['key' => 'kind', 'agg' => 'sum']]]])])->assertStatus(422);
        $this->assertSame(0, ReportViewsModel::query()->count());
    }

    public function test_a_shared_view_is_seen_by_others_but_only_its_owner_changes_it(): void
    {
        $shared = $this->postJson('/api/reports/view/files/views', ['name' => 'Team', 'shared' => true, 'state' => $this->state()])->assertCreated()->json('data');
        $this->postJson('/api/reports/view/files/views', ['name' => 'Mine only', 'state' => $this->state()])->assertCreated();

        $this->actingAsReader();

        $views = $this->api()['views'];
        $this->assertSame(['Team'], array_column($views, 'name'));
        $this->assertFalse($views[0]['mine']);
        $this->putJson("/api/reports/view/files/views/{$shared['uuid']}", ['name' => 'Taken', 'state' => $this->state()])->assertNotFound();
        $this->deleteJson("/api/reports/view/files/views/{$shared['uuid']}")->assertNotFound();
    }

    private function export(string $format, array $body = []): array
    {
        $run = $this->postJson('/api/reports/view/files/run', ['format' => $format, 'view' => 'Images', ...$body])->assertStatus(202)->json('data');
        $run = $this->getJson("/api/reports/runs/{$run['uuid']}")->assertOk()->json('data');
        $this->assertSame('completed', $run['status'], (string) $run['error_message']);

        return $run;
    }

    public function test_an_export_runs_in_the_background_and_its_csv_holds_every_matching_row_and_the_totals(): void
    {
        $run = $this->export('csv', [
            'filters' => ['kind' => ['operator' => 'in', 'value' => ['Image', 'PDF']]],
            'params' => ['sort' => 'size', 'order' => 'asc'], 'cols' => ['name', 'size'], 'aggs' => ['size' => 'sum'],
        ]);

        $this->assertSameIgnoringKeyOrder(['file' => 'Files - Images - '.now()->format('Y-m-d').'.csv', 'format' => 'csv', 'rows' => 3], array_diff_key($run['result'], ['size' => 1, 'preview' => 1]));
        $this->assertSame('Files: Images', $run['title']);
        $response = $this->get("/api/reports/runs/{$run['uuid']}/download")->assertOk();
        $this->assertStringContainsString('filename="Files - Images - '.now()->format('Y-m-d').'.csv"', (string) $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertSame(['"File","Size (bytes)"', '"hill.jpg","100"', '"river.png","300"', '"price list.pdf","1000"', '"Total","1400"'], explode("\n", $csv));
    }

    public function test_a_grouped_export_gathers_each_groups_rows_under_its_subtotal(): void
    {
        $run = $this->export('csv', ['group' => 'kind', 'cols' => ['name', 'size'], 'aggs' => ['size' => 'sum'], 'params' => ['sort' => 'size', 'order' => 'desc']]);

        $lines = explode("\n", $this->get("/api/reports/runs/{$run['uuid']}/download")->assertOk()->streamedContent());
        $this->assertSame('"Kind: Image · 2 rows","400"', $lines[1]);
        $this->assertSame(['"river.png","300"', '"hill.jpg","100"'], array_slice($lines, 2, 2));
        $this->assertContains('"Kind: PDF · 1 row","1000"', $lines);
        $this->assertSame('"Total","1450"', end($lines));
    }

    public function test_an_excel_export_keeps_numbers_as_numbers(): void
    {
        $run = $this->export('xlsx', ['cols' => ['name', 'size'], 'params' => ['sort' => 'size', 'order' => 'desc']]);

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, Storage::disk('local')->get(ReportsModel::where('uuid', $run['uuid'])->value('file_path')));
        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        $this->assertSame('File', $sheet->getCell('A1')->getValue());
        $this->assertSame('price list.pdf', $sheet->getCell('A2')->getValue());
        $this->assertSame(1000, $sheet->getCell('B2')->getValue());
        $this->assertSame(1450, $sheet->getCell('B6')->getValue());
    }

    public function test_a_pdf_export_is_made_and_a_pdf_of_too_many_rows_is_refused(): void
    {
        $run = $this->export('pdf');
        $this->assertSame(4, $run['result']['rows']);
        $this->assertStringStartsWith('%PDF', $this->get("/api/reports/runs/{$run['uuid']}/download")->assertOk()->streamedContent());

        MediaModel::factory()->count(ReportViewExportService::PDF_ROWS_LIMIT)->create(['created_at' => '2026-11-01 08:00:00']);
        $this->postJson('/api/reports/view/files/run', ['format' => 'pdf'])->assertStatus(422);
    }

    public function test_run_again_makes_a_new_run_and_a_waiting_run_can_be_canceled(): void
    {
        $first = $this->export('csv');
        $again = $this->postJson("/api/reports/runs/{$first['uuid']}/rerun")->assertStatus(202)->json('data');
        $this->assertNotSame($first['uuid'], $again['uuid']);
        $this->assertSame($first['params']['format'], $again['params']['format']);

        Queue::fake();
        $waiting = $this->postJson('/api/reports/view/files/run', ['format' => 'csv'])->assertStatus(202)->json('data');
        $this->assertSame('pending', $waiting['status']);
        $this->postJson("/api/reports/runs/{$waiting['uuid']}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled');
        $this->postJson("/api/reports/runs/{$first['uuid']}/cancel")->assertStatus(422);
    }

    /** an export that is running can be canceled; a running batch can't (its action is done in one step). */
    public function test_a_running_export_can_be_canceled_and_a_running_batch_cannot(): void
    {
        Queue::fake();
        $running = $this->postJson('/api/reports/view/files/run', ['format' => 'csv'])->assertStatus(202)->json('data');
        ReportsModel::query()->where('uuid', $running['uuid'])->update(['status' => 'running']);
        $this->postJson("/api/reports/runs/{$running['uuid']}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled');

        $batch = ReportsModel::factory()->create(['requested_by_id' => auth()->id(), 'type' => 'bulk', 'status' => 'running']);
        $this->postJson("/api/reports/runs/{$batch->uuid}/cancel")->assertStatus(422);
        $this->assertSame('running', $batch->fresh()->status);
    }

    /** canceled while it writes: the job stops at its next row check, keeps no file and is not marked failed. */
    public function test_an_export_canceled_while_it_runs_stops_and_keeps_no_file(): void
    {
        Queue::fake();
        $uuid = $this->postJson('/api/reports/view/files/run', ['format' => 'csv'])->assertStatus(202)->json('data.uuid');
        $run = ReportsModel::query()->where('uuid', $uuid)->firstOrFail();

        // the user presses Cancel as the first rows are read
        $canceled = false;
        $media = 'from '.DB::getQueryGrammar()->wrapTable('media'); // "media" on SQLite, `media` on MySQL
        DB::listen(function ($q) use ($run, &$canceled, $media) {
            if (! $canceled && str_contains($q->sql, $media)) {
                $canceled = true;
                DB::table('reports')->where('id', $run->id)->update(['status' => 'canceled']);
            }
        });
        (new GenerateReportJob($run->id))->handle();

        $run->refresh();
        $this->assertTrue($canceled);
        $this->assertSame('canceled', $run->status);
        $this->assertNull($run->file_path);
        $this->assertNull($run->error_message);
        $this->assertSame([], Storage::disk('local')->allFiles('report-runs/'.$run->uuid));
    }

    public function test_a_run_is_its_requesters_own(): void
    {
        $run = $this->export('csv');
        $this->actingAsReader();

        $this->getJson("/api/reports/runs/{$run['uuid']}")->assertNotFound();
        $this->get("/api/reports/runs/{$run['uuid']}/download")->assertNotFound();
    }

    /** the file is its requester's own, kept on the private disk, never a Media row that Media.list would show. */
    public function test_an_exports_file_is_private_and_never_a_media_file(): void
    {
        $run = $this->export('csv');

        $this->assertSame(4, MediaModel::query()->count());
        $row = ReportsModel::where('uuid', $run['uuid'])->firstOrFail();
        $this->assertNull($row->media_id);
        $this->assertStringStartsWith('report-runs/'.$run['uuid'].'/', $row->file_path);
        Storage::disk('local')->assertExists($row->file_path);
        $this->assertArrayNotHasKey('file_path', $run);
    }

    /** The run's page: the progress, the first rows of the file, and the day it is deleted (report_files_keep_days). */
    public function test_a_finished_run_shows_its_first_rows_and_the_day_its_file_is_deleted(): void
    {
        SettingsModel::query()->where('key', 'report_files_keep_days')->update(['value' => '3']);
        SettingsModel::bustCache();

        $run = $this->export('csv', ['cols' => ['name', 'size'], 'params' => ['sort' => 'size', 'order' => 'asc']]);

        $this->assertSame(100, $run['progress']);
        $this->assertSame(['File', 'Size (bytes)'], $run['result']['preview']['columns']);
        $this->assertSame([['tasks.csv', '50'], ['hill.jpg', '100']], array_slice($run['result']['preview']['rows'], 0, 2));
        $this->assertSame(3, $run['keep_days']);
        $this->assertEqualsWithDelta(now()->addDays(3)->getTimestamp(), strtotime($run['expires_at']), 5);
    }

    public function test_the_writer_reports_its_progress_as_rows_are_written(): void
    {
        $seen = [];
        $file = app(ReportViewExportService::class)->write(ReportDefinitions::find('files'), ['format' => 'csv'], function (int $done, int $total) use (&$seen) {
            $seen[] = [$done, $total];
        });
        @unlink($file['path']);

        $this->assertNotEmpty($seen);
        $this->assertSame([4, 4], end($seen));
    }

    /** a file past its keep date is deleted by the daily task; the run stays (expired) and can be run again. */
    public function test_an_expired_file_is_deleted_and_its_run_can_be_run_again(): void
    {
        $run = $this->export('csv');
        $path = ReportsModel::where('uuid', $run['uuid'])->value('file_path');

        $this->travel(6)->days();
        $this->artisan('reports:expire')->assertSuccessful();
        Storage::disk('local')->assertExists($path);

        $this->travel(2)->days();
        $this->artisan('reports:expire')->assertSuccessful();
        Storage::disk('local')->assertMissing($path);
        $this->getJson("/api/reports/runs/{$run['uuid']}")->assertOk()->assertJsonPath('data.status', 'expired');
        $this->get("/api/reports/runs/{$run['uuid']}/download")->assertStatus(410);
        $this->postJson("/api/reports/runs/{$run['uuid']}/rerun")->assertStatus(202);

        $lines = ActivityLogsModel::query()->where('type', AppLog::TYPE)->where('module', 'Reports')->pluck('action')->all();
        $this->assertContains('run.done', $lines);
        $this->assertContains('files.expired', $lines);
    }

    public function test_deleting_a_run_deletes_its_file(): void
    {
        $run = $this->export('csv');
        $path = ReportsModel::where('uuid', $run['uuid'])->value('file_path');

        $this->deleteJson("/api/reports/{$run['uuid']}/delete")->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    /** My exports and reports: the user's own runs, newest first, by tab, with each tab's count. */
    public function test_my_exports_lists_only_the_users_own_runs_by_tab(): void
    {
        $first = $this->export('csv');
        $second = $this->export('xlsx');
        Queue::fake();
        $waiting = $this->postJson('/api/reports/view/files/run', ['format' => 'csv'])->assertStatus(202)->json('data');
        $this->postJson('/api/reports/view/files/run', ['format' => 'pdf'])->assertStatus(202);
        $this->postJson("/api/reports/runs/{$waiting['uuid']}/cancel")->assertOk();
        ReportsModel::factory()->create(['requested_by_id' => UsersModel::factory()->create()->id, 'status' => 'completed']);

        $ready = $this->getJson('/api/reports/runs?tab=ready')->assertOk()->json('data');
        $this->assertSame([$second['uuid'], $first['uuid']], array_column($ready['data'], 'uuid'));
        $this->assertSame(['running' => 1, 'ready' => 2, 'failed' => 1], $ready['counts']);
        $this->assertSame([$waiting['uuid']], array_column($this->getJson('/api/reports/runs?tab=failed')->json('data.data'), 'uuid'));
        $this->assertSame('pending', $this->getJson('/api/reports/runs')->json('data.data.0.status'));
    }
}
