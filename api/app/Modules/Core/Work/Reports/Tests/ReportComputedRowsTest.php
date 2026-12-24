<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Reports\LiteralRows;
use App\Platform\Reports\Report;
use App\Platform\Reports\ReportDefinitions;
use App\Platform\Reports\ReportRow;
use Illuminate\Support\Facades\Storage;

/**
 * a report whose rows are worked out in code (Report::rows()) is read by the viewer like any query: filters,
 * sorts, search, quick-tab counts, totals, groups, the chart and the export, and its rows are worked out once per
 * request. A report gives exactly one of source() and rows(), and may declare the view it opens on.
 */
class ReportComputedRowsTest extends ReportsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        MediaModel::query()->forceDelete();
        foreach ([
            ['original_name' => 'river.png', 'extension' => 'png', 'mime_type' => 'image/png', 'size' => 300, 'created_at' => '2026-10-05 09:00:00'],
            ['original_name' => 'hill.jpg', 'extension' => 'jpg', 'mime_type' => 'image/jpeg', 'size' => 100, 'created_at' => '2026-10-05 15:00:00'],
            ['original_name' => 'price list.pdf', 'extension' => 'pdf', 'mime_type' => 'application/pdf', 'size' => 1000, 'created_at' => '2026-10-20 10:00:00'],
        ] as $file) {
            MediaModel::factory()->create($file);
        }
        ReportDefinitions::register('computed-files', ComputedFilesReport::class);
        ComputedFilesReport::$worked = 0;
    }

    protected function tearDown(): void
    {
        ReportDefinitions::register('computed-files', null);
        parent::tearDown();
    }

    private function api(string $path, array $query = []): array
    {
        return $this->getJson('/api/reports/view/computed-files/'.$path.'?'.http_build_query($query))->assertOk()->json('data');
    }

    public function test_computed_rows_filter_sort_search_and_total_like_a_query(): void
    {
        $rows = $this->api('rows', ['filters' => ['kind' => ['operator' => 'in', 'value' => ['Image']]], 'params' => ['sort' => 'kb', 'order' => 'asc']]);
        $this->assertSame(['hill.jpg', 'river.png'], array_column($rows['data'], 'name'));
        $this->assertEquals([0.1, 0.3], array_map('floatval', array_column($rows['data'], 'kb')));

        $this->assertSame(['price list.pdf'], array_column($this->api('rows', ['filters' => ['search' => ['operator' => 'contains', 'value' => 'price']]])['data'], 'name'));

        $agg = $this->api('aggregate', ['group' => 'kind', 'aggs' => ['kb' => 'sum']]);
        $this->assertSame(3, $agg['rows']);
        $this->assertEquals(1.4, $agg['totals']['kb']['value']);
        $this->assertEquals(['Image' => 0.4, 'Other' => 1.0], collect($agg['groups']['data'])->pluck('totals.kb.value', 'value')->all());

        $this->assertSame(['Image' => 2, 'Other' => 1], collect($this->api('counts')['values'])->pluck('count', 'value')->all());

        $chart = $this->api('chart', ['x' => 'uploaded_at', 'bucket' => 'month', 'ys' => [['key' => 'kb', 'agg' => 'count']]]);
        $this->assertSame(['2026-10'], $chart['categories']);
    }

    public function test_the_export_writes_the_computed_rows(): void
    {
        $csv = $this->get('/api/reports/view/computed-files/export?'.http_build_query(['params' => ['sort' => 'kb', 'order' => 'desc']]))->assertOk()->streamedContent();

        $lines = explode("\n", $csv);
        $this->assertSame('"File","Kind","Size (kB)","Uploaded"', $lines[0]);
        $this->assertCount(4, $lines);
        $this->assertStringStartsWith('"price list.pdf","Other"', $lines[1]);
    }

    public function test_the_rows_are_worked_out_once_for_every_use_of_one_report(): void
    {
        $report = new ComputedFilesReport;
        ReportRow::over($report)->count();
        ReportRow::over($report)->where('kind', 'Image')->get();
        $this->assertSame(1, ComputedFilesReport::$worked);

        $this->assertSame(0, ReportRow::over(new ComputedFilesReport)->where('kind', 'Video')->count());
        $this->assertSame(2, ComputedFilesReport::$worked);
    }

    public function test_no_rows_is_an_empty_report(): void
    {
        MediaModel::query()->forceDelete();

        $this->assertSame([], $this->api('rows')['data']);
        $this->assertSame(0, $this->api('aggregate')['rows']);
    }

    public function test_literal_rows_hold_more_rows_than_one_compound_select_may(): void
    {
        $cols = ['id' => 'key', 'name' => 'text', 'amount' => 'money'];
        $rows = array_map(fn ($i) => ['id' => $i, 'name' => "row {$i}", 'amount' => $i * 1.5], range(1, 650));
        $q = LiteralRows::query($cols, $rows);

        $this->assertSame(650, $q->count());
        $this->assertEqualsWithDelta(array_sum(array_column($rows, 'amount')), (float) $q->sum('amount'), 0.01);
        $this->assertSame(650, (int) $q->orderByDesc('amount')->value('id'));
    }

    public function test_a_report_declares_the_view_it_opens_on_and_a_wrong_one_fails(): void
    {
        $def = $this->getJson('/api/reports/view/computed-files')->assertOk()->json('data');
        $this->assertSame(['name', 'kb'], $def['view']['cols']);
        $this->assertSame('pie', $def['view']['chart']['type']);
        $this->assertNull($this->getJson('/api/reports/view/files')->json('data.view'));

        $wrong = new class extends ComputedFilesReport
        {
            public function view(): array
            {
                return ['chart' => ['type' => 'column', 'x' => 'kind', 'ys' => [['key' => 'name', 'agg' => 'sum']]]];
            }
        };
        $this->expectException(\LogicException::class);
        $wrong->toDefinition();
    }

    public function test_a_report_gives_exactly_one_of_source_and_rows(): void
    {
        $neither = new class extends Report
        {
            public function key(): string
            {
                return 'neither';
            }

            public function name(): string
            {
                return 'Neither';
            }

            public function module(): string
            {
                return MediaModel::MODULE;
            }

            public function fields(): array
            {
                return [['key' => 'name', 'type' => 'text']];
            }
        };

        $this->expectException(\LogicException::class);
        $neither->toDefinition();
    }
}
