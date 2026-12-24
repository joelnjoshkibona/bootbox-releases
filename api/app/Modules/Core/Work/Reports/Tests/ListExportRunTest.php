<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Platform\Support\Export\ListExportRuns;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A list's export as a run: POST starts it (202) and the file it makes is the one GET sends at once; its page shows
 * the first rows, and it may be canceled while it waits or run again. A lost permission fails it. With no module that
 * keeps runs, POST sends the file at once.
 */
class ListExportRunTest extends TestCase
{
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_post_makes_the_same_file_as_get_in_a_run_with_its_first_rows(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner', userAttributes: ['name' => 'Amina Juma']);
        $this->makeUserIn($org, 'editor', userAttributes: ['name' => 'Omari Said']);
        $as = $this->asUserIn($owner, $org);
        $path = "/api/locations/{$org->uuid}/users/export";

        $csv = $this->get($path, $as)->assertOk()->streamedContent();
        $started = $this->postJson($path, [], $as)->assertStatus(202)->json('data');
        $this->assertSame(['list', 'export', 'csv'], [$started['type'], $started['kind'], $started['format']]);

        $run = $this->getJson("/api/reports/runs/{$started['uuid']}", $as)->assertOk()->json('data');
        $this->assertSame('completed', $run['status'], (string) $run['error_message']);
        $this->assertSame($csv, $this->get("/api/reports/runs/{$run['uuid']}/download", $as)->assertOk()->streamedContent());
        $this->assertSame(substr_count($csv, "\n"), $run['result']['rows']);
        $this->assertContains('Amina Juma', array_merge(...$run['result']['preview']['rows']));
        $this->assertArrayNotHasKey('csv', $run['params']); // what was asked, never the class that made it
        $this->assertStringNotContainsString('.csv', $run['title']);

        // Run again: a new run with the same view
        $again = $this->postJson("/api/reports/runs/{$run['uuid']}/rerun", [], $as)->assertStatus(202)->json('data');
        $this->assertNotSame($run['uuid'], $again['uuid']);
        $this->assertSame($csv, $this->get("/api/reports/runs/{$again['uuid']}/download", $as)->assertOk()->streamedContent());
    }

    public function test_a_waiting_list_export_can_be_canceled_and_a_lost_permission_fails_it(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');
        $as = $this->asUserIn($owner, $org);

        Queue::fake();
        $waiting = $this->postJson("/api/locations/{$org->uuid}/users/export", [], $as)->assertStatus(202)->json('data');
        $this->postJson("/api/reports/runs/{$waiting['uuid']}/cancel", [], $as)->assertOk()->assertJsonPath('data.status', 'canceled');

        // the permission is checked again when the file is made
        $run = ReportsModel::query()->where('uuid', $waiting['uuid'])->firstOrFail();
        $run->update(['status' => 'pending', 'params' => ['permission' => 'Nobody.has'] + $run->params]);
        $job = new GenerateReportJob($run->id);
        try { // as the queue's worker does: the job throws, and its failed() marks the run
            $job->handle();
        } catch (\RuntimeException $e) {
            $job->failed($e);
        }
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertStringContainsString('no longer see this list', (string) $run->fresh()->error_message);
    }

    public function test_with_no_module_keeping_runs_post_sends_the_file_at_once(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $this->app->offsetUnset(ListExportRuns::class);

        $this->post("/api/locations/{$org->uuid}/users/export", [], $as)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $this->assertSame(0, ReportsModel::query()->where('type', 'list')->count());
    }
}
