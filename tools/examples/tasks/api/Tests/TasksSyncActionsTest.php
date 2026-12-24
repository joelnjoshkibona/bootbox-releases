<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The example's own check that an action made on the phone without signal arrives through the sync push. */
class TasksSyncActionsTest extends TestCase
{
    use WorksInOrganizations;

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asMember($user, $org);
    }

    private function push(array $as, array $change): array
    {
        return $this->postJson('/api/sync/push', ['changes' => [$change]], $as)->assertOk()->json('data.results.0');
    }

    public function test_an_action_made_offline_runs_through_its_own_service_once(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $as = $this->as($owner, $org);
        $uuid = $this->postJson('/api/tasks/create', ['name' => 'Inspect the roof', 'location_id' => $org->id], $as)->assertCreated()->json('data.uuid');

        $reassign = ['key' => 'phone-a1', 'module' => 'Tasks', 'op' => 'action', 'name' => 'reassign', 'id' => $uuid, 'input' => ['assignee_id' => $owner->id], 'version' => 1];
        $done = $this->push($as, $reassign);
        $this->assertSame(['done', $owner->id, 2], [$done['status'], $done['record']['assignee_id'], $done['record']['version']]);
        // the phone shows a link by its name: the record carries the records it links (module.json "references")
        $this->assertSame($owner->name, $done['record']['assignee']['name']);
        $this->assertSame('Kilima Retail', $done['record']['location']['name']);
        $pulled = collect($this->getJson('/api/sync/changes?modules=Tasks', $this->as($owner, $org))->assertOk()->json('data.changes'))->firstWhere('id', $uuid);
        $this->assertSame($owner->name, $pulled['record']['assignee']['name']);
        $this->assertSame($done, $this->push($this->as($owner, $org), $reassign), 'a resend gets the same answer');

        // a stale version is a conflict, as for an edit; the action's own rules refuse with their reason
        $this->assertSame('conflict', $this->push($this->as($owner, $org), ['key' => 'phone-a2', 'module' => 'Tasks', 'op' => 'action', 'name' => 'close', 'id' => $uuid, 'version' => 1])['status']);
        $refused = $this->push($this->as($owner, $org), ['key' => 'phone-a3', 'module' => 'Tasks', 'op' => 'action', 'name' => 'reassign', 'id' => $uuid, 'input' => [], 'version' => 2]);
        $this->assertSame('refused', $refused['status']);
        $this->assertArrayHasKey('assignee_id', $refused['errors']);

        $closed = $this->push($this->as($owner, $org), ['key' => 'phone-a4', 'module' => 'Tasks', 'op' => 'action', 'name' => 'close', 'id' => $uuid, 'version' => 2]);
        $this->assertSame('done', $closed['status']);
        $this->assertSame('done', TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->first()->statusCode());
        $this->assertSame('refused', $this->push($this->as($owner, $org), ['key' => 'phone-a5', 'module' => 'Tasks', 'op' => 'action', 'name' => 'fly', 'id' => $uuid, 'version' => 3])['status']);
    }

    public function test_an_action_waiting_for_approval_or_without_permission_is_refused_offline(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $uuid = $this->postJson('/api/tasks/create', ['name' => 'Inspect the roof', 'location_id' => $org->id], $this->as($owner, $org))->assertCreated()->json('data.uuid');

        $reader = $this->makeMember($org, 'viewer', [$this->makeCustomRole($org, 'Readers', ['Tasks.list', 'Tasks.view', 'Tasks.edit'])]);
        $refused = $this->push($this->as($reader, $org), ['key' => 'phone-b1', 'module' => 'Tasks', 'op' => 'action', 'name' => 'close', 'id' => $uuid, 'version' => 1]);
        $this->assertSame(['refused', 'You may not do this (Tasks.close).'], [$refused['status'], $refused['reason']]);

        CurrentOrganization::instance()->run($org, fn () => RequestTypesCatalog::ensure()); // Close now waits for approval
        $admin = $this->makeMember($org, 'admin'); // whom the workflow asks to wait (as TasksActionsTest)
        $waits = $this->push($this->as($admin, $org), ['key' => 'phone-b2', 'module' => 'Tasks', 'op' => 'action', 'name' => 'close', 'id' => $uuid, 'version' => 1]);
        $this->assertSame('refused', $waits['status']);
        $this->assertStringContainsString('needs approval', $waits['reason']);
        $this->assertSame('open', TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->first()->statusCode());
    }
}
