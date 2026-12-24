<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Content\Media\Reports\FilesReport;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Reports\ReportDefinitions;
use Illuminate\Support\Facades\Storage;

/**
 * the report viewer's API, over the Files report the Media module declares, and a report that declares no
 * quick tabs and no sorts.
 */
class ReportViewerTest extends ReportsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        MediaModel::query()->forceDelete();
        foreach ([
            ['original_name' => 'river.png', 'extension' => 'png', 'mime_type' => 'image/png', 'size' => 300],
            ['original_name' => 'hill.jpg', 'extension' => 'jpg', 'mime_type' => 'image/jpeg', 'size' => 100],
            ['original_name' => 'price list.pdf', 'extension' => 'pdf', 'mime_type' => 'application/pdf', 'size' => 1000],
            ['original_name' => 'tasks.csv', 'extension' => 'csv', 'mime_type' => 'text/csv', 'size' => 50],
        ] as $file) {
            MediaModel::factory()->create($file);
        }
    }

    protected function tearDown(): void
    {
        ReportDefinitions::register('plain-files', null);
        parent::tearDown();
    }

    private function rows(array $query = []): array
    {
        return $this->getJson('/api/reports/view/files/rows?'.http_build_query($query))->assertOk()->json('data');
    }

    public function test_the_catalog_lists_the_reports_the_modules_declare(): void
    {
        $keys = collect($this->getJson('/api/reports/catalog')->assertOk()->json('data.data'))->pluck('key');

        $this->assertContains('files', $keys);
    }

    public function test_a_report_declares_its_quick_tabs_and_sorts(): void
    {
        $def = $this->getJson('/api/reports/view/files')->assertOk()->json('data');

        $this->assertSame(['key' => 'kind', 'values' => FilesReport::KINDS], $def['quick']);
        $this->assertSame(['uploaded_at', 'size', 'name'], array_column($def['sorts'], 'value'));
        $this->assertSame('sum', collect($def['fields'])->firstWhere('key', 'size')['agg']);
    }

    public function test_without_quick_or_sorts_there_are_no_tabs_and_the_date_and_number_fields_sort(): void
    {
        ReportDefinitions::register('plain-files', PlainFilesReport::class);

        $def = $this->getJson('/api/reports/view/plain-files')->assertOk()->json('data');
        $this->assertNull($def['quick']);
        $this->assertSame(['size', 'uploaded_at'], array_column($def['sorts'], 'value'));

        $counts = $this->getJson('/api/reports/view/plain-files/counts')->assertOk()->json('data');
        $this->assertSame([], $counts['values']);
    }

    public function test_rows_filter_sort_and_search_by_the_list_contract(): void
    {
        $images = $this->rows(['filters' => ['kind' => ['operator' => 'in', 'value' => ['Image']]], 'params' => ['sort' => 'size', 'order' => 'desc']]);
        $this->assertSame(['river.png', 'hill.jpg'], array_column($images['data'], 'name'));
        $this->assertSame(2, $images['meta']['total']);

        $search = $this->rows(['filters' => ['search' => ['operator' => 'contains', 'value' => 'price']]]);
        $this->assertSame(['price list.pdf'], array_column($search['data'], 'name'));

        $kindFilter = collect($images['filterFields'])->firstWhere('key', 'kind');
        $this->assertSame('select', $kindFilter['type']);
    }

    public function test_only_the_declared_sorts_and_fields_are_used(): void
    {
        // An undeclared sort falls back to the first declared one; an undeclared filter is ignored.
        $rows = $this->rows(['filters' => ['file_path' => ['operator' => 'eq', 'value' => 'nothing']], 'params' => ['sort' => 'file_path']]);

        $this->assertSame(4, $rows['meta']['total']);
        $this->assertSame('uploaded_at', $rows['params']['sort']);
    }

    public function test_the_aggregate_covers_every_matching_row_whatever_the_page(): void
    {
        $agg = $this->getJson('/api/reports/view/files/aggregate?'.http_build_query(['params' => ['per_page' => 1, 'page' => 2]]))->assertOk()->json('data');
        $this->assertSame(4, $agg['rows']);
        $this->assertEquals(1450, $agg['totals']['size']['value']);

        $avg = $this->getJson('/api/reports/view/files/aggregate?'.http_build_query(['aggs' => ['size' => 'max'], 'filters' => ['kind' => ['operator' => 'in', 'value' => ['Image']]]]))->assertOk()->json('data');
        $this->assertSame(2, $avg['rows']);
        $this->assertEquals(['agg' => 'max', 'value' => 300], $avg['totals']['size']);
    }

    public function test_the_quick_tabs_count_each_value_and_all_without_the_tabs_own_filter(): void
    {
        $counts = $this->getJson('/api/reports/view/files/counts?'.http_build_query(['filters' => ['kind' => ['operator' => 'in', 'value' => ['PDF']]]]))->assertOk()->json('data');

        $this->assertSame('kind', $counts['field']);
        $this->assertSame(4, $counts['all']);
        $this->assertSame(['Image' => 2, 'PDF' => 1, 'Sheet' => 1, 'Video' => 0, 'Document' => 0], collect($counts['values'])->pluck('count', 'value')->all());
    }

    public function test_all_rows_is_refused_above_the_setting_so_the_report_is_exported_instead(): void
    {
        SettingsModel::query()->where('key', 'report_all_rows_limit')->update(['value' => '3']);
        SettingsModel::bustCache();

        $this->getJson('/api/reports/view/files/rows?'.http_build_query(['params' => ['paginate' => 'false']]))->assertStatus(422)->assertJsonPath('data.limit', 3);
        $this->assertCount(2, $this->rows(['params' => ['paginate' => 'false'], 'filters' => ['kind' => ['operator' => 'in', 'value' => ['Image']]]])['data']);
    }

    public function test_the_export_writes_every_matching_row_with_the_reports_columns(): void
    {
        $csv = $this->get('/api/reports/view/files/export?'.http_build_query(['filters' => ['kind' => ['operator' => 'in', 'value' => ['Image']]], 'params' => ['sort' => 'size', 'order' => 'asc']]))->assertOk()->streamedContent();

        $lines = explode("\n", $csv);
        $this->assertSame('"File","Kind","Extension","Size (bytes)","Uploaded by","Uploaded"', $lines[0]);
        $this->assertCount(3, $lines);
        $this->assertStringStartsWith('"hill.jpg","Image"', $lines[1]);
    }

    public function test_a_user_without_the_permissions_cannot_open_a_report(): void
    {
        $this->actingAsUserWithoutPermission();

        $this->getJson('/api/reports/view/files')->assertForbidden();
    }

    public function test_an_unknown_report_is_not_found(): void
    {
        $this->getJson('/api/reports/view/nothing-here')->assertNotFound();
    }
}
