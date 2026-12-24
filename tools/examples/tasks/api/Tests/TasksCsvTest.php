<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The example's own check of its list's CSV: the web's words as headers, a status by name, another organization's rows left out. */
class TasksCsvTest extends TestCase
{
    use WorksInOrganizations;

    public function test_the_list_exports_its_view_with_the_webs_words(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->asMember($this->makeMember($org, 'owner'), $org);
        $other = $this->makeOrganization('Another Shop');
        CurrentOrganization::instance()->run($org, fn () => TasksModel::factory()->create(['name' => 'Count the shelves', 'due_date' => '2026-12-01']));
        CurrentOrganization::instance()->run($other, fn () => TasksModel::factory()->create(['name' => 'Not ours']));

        $response = $this->get('/api/tasks/list/export', $as)->assertOk();
        $this->assertMatchesRegularExpression('/^attachment; filename="Tasks - \d{4}-\d{2}-\d{2}\.csv"$/', (string) $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $lines = explode("\n", $csv);

        $this->assertSame('"Name","Status","Due","Assignee","Location","Created"', $lines[0]);
        $this->assertStringContainsString('"Count the shelves","Open","1 Dec 2026"', $lines[1]);
        $this->assertStringNotContainsString('Not ours', $csv);
    }
}
