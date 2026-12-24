<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** the example task's declared actions, Close (confirm, bulk, approval) and Reassign (fields). */
class TasksActionsTest extends TestCase
{
    use WorksInOrganizations;

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asMember($user, $org);
    }

    private function task(array $as, $location, string $name = 'Inspect the roof'): string
    {
        return $this->postJson('/api/tasks/create', ['name' => $name, 'location_id' => $location->id], $as)->assertCreated()->json('data.uuid');
    }

    private function codeOf(string $uuid): ?string
    {
        return TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->first()->statusCode();
    }

    public function test_an_owner_closes_and_reassigns_a_task(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $as = $this->as($owner, $org);
        $uuid = $this->task($as, $org);

        $this->postJson("/api/tasks/{$uuid}/close", [], $as)->assertOk()->assertJsonPath('data.uuid', $uuid);
        $this->assertSame('done', $this->codeOf($uuid));
        $this->postJson("/api/tasks/{$uuid}/close", [], $as)->assertStatus(422)->assertJsonPath('message', 'Close is for one that is Open, In progress or Blocked: this one is Done.');

        $this->postJson("/api/tasks/{$uuid}/reassign", [], $as)->assertStatus(422)->assertJsonValidationErrors('assignee_id');
        $this->postJson("/api/tasks/{$uuid}/reassign", ['assignee_id' => $owner->id, 'name' => 'Not a field of the action'], $as)->assertOk()->assertJsonPath('data.assignee_id', $owner->id);
        $this->assertSame('Inspect the roof', TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->value('name'));
    }

    public function test_an_action_needs_its_permission_and_a_record_in_reach(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $arusha = $this->makeBranch($org, 'Arusha Branch');
        $moshi = $this->makeBranch($org, 'Moshi Branch');
        $owner = $this->as($this->makeMember($org, 'owner'), $org);
        $atArusha = $this->task($owner, $arusha);
        $status = fn () => TasksModel::query()->withoutGlobalScopes()->where('uuid', $atArusha)->value('task_status_id');
        $before = $status();

        $atMoshi = $this->as($this->makeMember($org, 'admin', [], $moshi), $org);
        $this->postJson("/api/tasks/{$atArusha}/reassign", ['assignee_id' => 1], $atMoshi)->assertNotFound();

        $viewer = $this->makeCustomRole($org, 'Viewer', ['Tasks.list', 'Tasks.view']);
        $this->postJson("/api/tasks/{$atArusha}/close", [], $this->as($this->makeMember($org, 'viewer', [$viewer]), $org))->assertForbidden();

        $other = $this->makeOrganization('Pwani Agro');
        $this->postJson("/api/tasks/{$atArusha}/close", [], $this->as($this->makeMember($other, 'owner'), $other))->assertNotFound();
        $this->assertSame($before, $status()); // nothing ran
    }

    public function test_under_its_workflow_close_goes_through_approval_and_runs_once_approved(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $admin = $this->makeMember($org, 'admin');
        $uuid = $this->task($this->as($owner, $org), $org);
        // The catalog gives the organization a workflow for every approval action, Close among them
        CurrentOrganization::instance()->run($org, fn () => RequestTypesCatalog::ensure());

        $as = $this->as($admin, $org);
        $this->postJson("/api/tasks/{$uuid}/close", [], $as)->assertStatus(409)->assertJsonPath('data.approval', true);
        $this->getJson("/api/approvals/gate?action=Tasks.close&subject_type=Tasks&subject_id={$uuid}", $as)->assertOk()->assertJsonPath('data.needed', true)
            ->assertJsonPath('data.preview.effect', 'The task is marked Done.');
        $request = $this->postJson('/api/approvals/gate/requests', ['action' => 'Tasks.close', 'subject_type' => 'Tasks', 'subject_id' => $uuid, 'note' => 'Finished'], $as)
            ->assertCreated()->assertJsonPath('data.subjectLabel', 'Inspect the roof')->json('data');
        $this->assertSame('open', $this->codeOf($uuid));

        $this->postJson("/api/requests/{$request['id']}/act", ['decision' => 'approve'], $this->as($owner, $org))->assertOk();
        $this->assertSame('done', $this->codeOf($uuid));
    }

    public function test_bulk_close_does_the_rows_it_can_and_skips_the_rest_with_the_reason(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $a = $this->task($as, $org, 'A');
        $b = $this->task($as, $org, 'B');
        $this->postJson("/api/tasks/{$b}/close", [], $as)->assertOk();

        $this->postJson('/api/tasks/bulk-action', ['action' => 'close', 'ids' => [$a, $b]], $as)->assertOk()
            ->assertJsonPath('data.done', 1)->assertJsonPath('data.skipped.0.reason', 'Close is for one that is Open, In progress or Blocked: this one is Done.');
        $this->assertSame('done', $this->codeOf($a));
        $this->postJson('/api/tasks/bulk-action', ['action' => 'reassign', 'ids' => [$a]], $as)->assertStatus(422);
    }

    public function test_a_batch_that_waits_is_one_request_decided_as_a_whole(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $admin = $this->makeMember($org, 'admin');
        $o = $this->as($owner, $org);
        [$a, $b, $c, $d] = array_map(fn ($n) => $this->task($o, $org, $n), ['A', 'B', 'C', 'D']);
        $this->postJson("/api/tasks/{$b}/close", [], $o)->assertOk();
        CurrentOrganization::instance()->run($org, fn () => RequestTypesCatalog::ensure()); // Close starts with its approval on
        $batch = fn (array $ids, array $more = []) => $this->postJson('/api/tasks/bulk-action', ['action' => 'close', 'ids' => $ids] + $more, $this->as($admin, $org));
        $ask = ['_approval' => ['note' => 'Month end']];

        // what it covers, and what is left out and why
        $held = $batch([$a, $b, $c])->assertStatus(409)->json('data');
        $this->assertSame([true, 'Tasks.close', '2 records', ['A', 'C'], 'B'], [$held['approval'], $held['action'], $held['label'], array_column($held['rows']['first'], 'label'), $held['rows']['left_out'][0]['label']]);
        $request = $batch([$a, $b, $c], $ask)->assertStatus(202)->json('data.approval_request.uuid');
        $this->assertSame(['open', 'open'], [$this->codeOf($a), $this->codeOf($c)]);
        $this->assertStringContainsString('already waits', $batch([$a])->assertStatus(422)->json('message'));

        // approved: each is checked again; one closed meanwhile is skipped with why, the others are done by the one who asked
        $this->postJson("/api/tasks/{$c}/close", [], $this->as($owner, $org))->assertOk();
        $this->postJson("/api/requests/{$request}/act", ['decision' => 'approve'], $this->as($owner, $org))->assertOk();
        $view = $this->getJson("/api/requests/{$request}/view", $this->as($owner, $org))->assertOk()->json('data');
        $this->assertSame([null, 2], [$view['not_run_reason'], $view['rows']['count']]);
        $this->getJson("/api/requests/{$request}/rows", $this->as($owner, $org))->assertOk()->assertJsonPath('data.1.label', 'C');
        $this->assertSame([null, 1, 1], [$view['rows']['run'], $view['rows']['outcome']['done'], $view['rows']['outcome']['not_done']]); // the run's page is the one who asked's own
        $mine = $this->getJson("/api/requests/{$request}/view", $this->as($admin, $org))->json('data.rows.run');
        $run = $this->getJson("/api/reports/runs/{$mine}", $this->as($admin, $org))->assertOk()->json('data');
        $this->assertSame(['completed', 1, 'C', 'done'], [$run['status'], $run['result']['done'], $run['result']['skipped'][0]['label'], $this->codeOf($a)]);

        // rejected: nothing; and who may no longer do it gets nothing done
        $no = $batch([$d], $ask)->assertStatus(202)->json('data.approval_request.uuid');
        $this->postJson("/api/requests/{$no}/act", ['decision' => 'reject', 'comment' => 'Not yet'], $this->as($owner, $org))->assertOk();
        $late = $batch([$d], $ask)->assertStatus(202)->json('data.approval_request.uuid');
        $this->putJson("/api/users/{$admin->uuid}/main-role", ['main_role' => 'viewer'], $this->as($owner, $org))->assertOk();
        $this->postJson("/api/requests/{$late}/act", ['decision' => 'approve'], $this->as($owner, $org))->assertOk();
        $this->assertStringContainsString('may no longer', (string) $this->getJson("/api/requests/{$late}/view", $this->as($owner, $org))->json('data.not_run_reason'));
        $this->assertSame('open', $this->codeOf($d));
    }
}
