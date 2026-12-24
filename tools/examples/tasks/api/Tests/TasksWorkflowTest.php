<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The example task's own fields: its workflow status, due date and assignee, and the lists they drive. */
class TasksWorkflowTest extends TestCase
{
    use WorksInOrganizations;

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asMember($user, $org);
    }

    /** @return array<string, int> status ids by code, as the organization's lookup has them */
    private function statuses(array $as): array
    {
        return array_column($this->getJson('/api/workflow-statuses?workflow=task', $as)->assertOk()->json('data'), 'id', 'code');
    }

    public function test_a_new_task_starts_in_the_first_status_and_moves_by_its_code(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $as = $this->as($owner, $org);
        $s = $this->statuses($as);
        $this->assertSame(['open', 'doing', 'blocked', 'done', 'canceled'], array_keys($s));

        $uuid = $this->postJson('/api/tasks/create', ['name' => 'Inspect the roof', 'location_id' => $org->id, 'due_date' => '2026-12-01', 'assignee_id' => $owner->id], $as)
            ->assertCreated()->assertJsonPath('data.task_status_id', $s['open'])->assertJsonPath('data.due_date', '2026-12-01')->json('data.uuid');
        $this->putJson("/api/tasks/{$uuid}/edit", ['task_status_id' => $s['done']], $as)->assertOk();

        $this->assertSame('done', TasksModel::query()->where('uuid', $uuid)->first()->statusCode());
        $this->assertSame(1, TasksModel::whereStatus('done')->count());
        $this->getJson("/api/tasks/{$uuid}/view", $as)->assertOk()->assertJsonPath('data.assignee.name', $owner->name)->assertJsonPath('data.location.name', 'Kilima Retail');
    }

    public function test_the_list_filters_and_counts_by_status_and_sorts_by_due_date(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $s = $this->statuses($as);
        foreach ([['A', 'open', '2026-12-03'], ['B', 'open', '2026-12-01'], ['C', 'done', '2026-12-02']] as [$name, $code, $due]) {
            $this->postJson('/api/tasks/create', ['name' => $name, 'location_id' => $org->id, 'task_status_id' => $s[$code], 'due_date' => $due], $as)->assertCreated();
        }

        $open = $this->getJson('/api/tasks/list?filters[task_status_id][operator]=in&filters[task_status_id][value][]='.$s['open'].'&params[sort]=due_date&params[order]=asc', $as)->assertOk()->json('data.data');
        $this->assertSame(['B', 'A'], array_column($open, 'name'));

        // Quick tabs' counts: the list's own scope, grouped by status
        $counts = collect($this->getJson('/api/list-counts/tasks?field=task_status_id', $as)->assertOk()->json('data.data'))->pluck('count', 'value')->all();
        $this->assertEquals([$s['open'] => 2, $s['done'] => 1], $counts);
    }

    public function test_a_status_assignee_or_date_from_elsewhere_is_refused(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Pwani Agro');
        $stranger = $this->makeMember($other, 'owner');
        $theirStatus = $this->statuses($this->as($stranger, $other))['open'];

        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $this->postJson('/api/tasks/create', ['name' => 'X', 'location_id' => $org->id, 'task_status_id' => $theirStatus], $as)->assertStatus(422)->assertJsonValidationErrors('task_status_id');
        $this->postJson('/api/tasks/create', ['name' => 'X', 'location_id' => $org->id, 'assignee_id' => $stranger->id], $as)->assertStatus(422)->assertJsonValidationErrors('assignee_id');
        $this->postJson('/api/tasks/create', ['name' => 'X', 'location_id' => $org->id, 'due_date' => '1 Dec'], $as)->assertStatus(422)->assertJsonValidationErrors('due_date');
    }
}
