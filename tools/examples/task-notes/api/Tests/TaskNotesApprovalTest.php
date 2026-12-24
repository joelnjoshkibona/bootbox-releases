<?php

namespace App\Modules\Custom\Work\TaskNotes\Tests;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The example's own check that a module's delete and an action nobody marked can wait for approval, with nothing in the
 * module about it, and that no way in gets round it: its own route, a task's tab, a change made on the phone, a batch.
 */
class TaskNotesApprovalTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private UsersModel $owner;

    private UsersModel $admin;

    private function as(UsersModel $user): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asUserIn($user, $this->org);
    }

    public function test_a_delete_switched_on_waits_whichever_way_it_comes(): void
    {
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->owner = $this->makeUserIn($this->org, 'owner');
        $this->admin = $this->makeUserIn($this->org, 'admin');
        $task = $this->postJson('/api/tasks/create', ['name' => 'Inspect the roof', 'location_id' => $this->org->id], $this->as($this->owner))->assertCreated()->json('data.uuid');
        $note = $this->postJson("/api/tasks/{$task}/notes/create", ['title' => 'Bring a ladder'], $this->as($this->owner))->assertCreated()->json('data.uuid');
        foreach (['Tasks.delete', 'TaskNotes.delete', 'Tasks.reassign'] as $code) {
            $this->postJson("/api/request-types/actions/{$code}/active", ['active' => true], $this->as($this->owner))->assertOk()->assertJsonPath('data.active', true);
        }

        $this->deleteJson("/api/tasks/{$task}/delete", [], $this->as($this->admin))->assertStatus(409)->assertJsonPath('data.approval', true);
        $this->deleteJson("/api/task-notes/{$note}/delete", [], $this->as($this->admin))->assertStatus(409);
        $this->getJson("/api/tasks/{$task}/notes/{$note}/delete/check", $this->as($this->admin))->assertOk()->assertJsonPath('data.approval', true);
        $this->deleteJson("/api/tasks/{$task}/notes/{$note}/delete", [], $this->as($this->admin))->assertStatus(409);
        $pushed = $this->postJson('/api/sync/push', ['changes' => [['key' => 'phone-d1', 'module' => 'Tasks', 'op' => 'delete', 'id' => $task, 'version' => 1]]], $this->as($this->admin))->assertOk()->json('data.results.0');
        $this->assertSame(['refused', 'This needs approval: do it with signal, to send it for approval.'], [$pushed['status'], $pushed['reason']]);
        $this->postJson("/api/tasks/{$task}/reassign", ['assignee_id' => $this->admin->id], $this->as($this->admin))->assertStatus(409)->assertJsonPath('data.approval', true);

        $row = TasksModel::query()->withoutGlobalScopes()->where('uuid', $task)->firstOrFail();
        $this->assertNull($row->assignee_id);
        $this->assertSame(1, TaskNotesModel::query()->withoutGlobalScopes()->where('uuid', $note)->whereNull('deleted_at')->count());

        $request = $this->postJson('/api/approvals/gate/requests', ['action' => 'TaskNotes.delete', 'subject_type' => 'TaskNotes', 'subject_id' => $note], $this->as($this->admin))->assertCreated()->json('data.uuid');
        $this->postJson("/api/requests/{$request}/act", ['decision' => 'approve'], $this->as($this->owner))->assertOk()->assertJsonPath('data.not_run_reason', null);
        $this->assertSame(0, TaskNotesModel::query()->withoutGlobalScopes()->where('uuid', $note)->whereNull('deleted_at')->count());
    }

    public function test_a_save_switched_on_waits_whichever_way_it_comes(): void
    {
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->owner = $this->makeUserIn($this->org, 'owner');
        $this->admin = $this->makeUserIn($this->org, 'admin');
        $task = $this->postJson('/api/tasks/create', ['name' => 'Inspect the roof', 'location_id' => $this->org->id], $this->as($this->owner))->assertCreated()->json('data.uuid');
        $note = $this->postJson("/api/tasks/{$task}/notes/create", ['title' => 'Bring a ladder'], $this->as($this->owner))->assertCreated()->json('data.uuid');
        foreach (['Tasks.create', 'Tasks.edit', 'TaskNotes.create', 'TaskNotes.edit'] as $code) {
            $this->postJson("/api/request-types/actions/{$code}/active", ['active' => true], $this->as($this->owner))->assertOk()->assertJsonPath('data.active', true);
        }

        $this->postJson('/api/tasks/create', ['name' => 'Paint', 'location_id' => $this->org->id], $this->as($this->admin))->assertStatus(409)->assertJsonPath('data.approval', true);
        $this->putJson("/api/tasks/{$task}/notes/{$note}/edit", ['title' => 'Bring two ladders'], $this->as($this->admin))->assertStatus(409)->assertJsonPath('data.changes.0.now', 'Bring two ladders');
        $push = fn (string $op, string $id, array $more) => $this->postJson('/api/sync/push', ['changes' => [['key' => "phone-{$op}", 'module' => 'Tasks', 'op' => $op, 'id' => $id] + $more]], $this->as($this->admin))->assertOk()->json('data.results.0');
        $why = 'This needs approval: do it with signal, to send it for approval.';
        $this->assertSame($why, $push('edit', $task, ['version' => 1, 'record' => ['name' => 'Inspect the walls']])['reason']);
        $this->assertSame($why, $push('create', '0b8f2c5e-3a55-4a3f-9d0e-2f1f5a4c7e11', ['record' => ['name' => 'Paint', 'location_id' => $this->org->id]])['reason']);
        $this->assertSame($why, $push('attach', $task, ['name' => 'photo', 'file' => ['name' => 'roof.jpg', 'data' => base64_encode('x')]])['reason']);
        $this->assertSame([1, 'Inspect the roof'], [TasksModel::query()->withoutGlobalScopes()->count(), TasksModel::query()->withoutGlobalScopes()->sole()->name]);

        // a note made on the task's tab becomes the task's
        $request = $this->postJson("/api/tasks/{$task}/notes/create", ['title' => 'Bring rope', '_approval' => ['note' => '']], $this->as($this->admin))->assertStatus(202)->json('data.approval_request.uuid');
        $this->postJson("/api/requests/{$request}/act", ['decision' => 'approve'], $this->as($this->owner))->assertOk()->assertJsonPath('data.not_run_reason', null);
        $made = TaskNotesModel::query()->withoutGlobalScopes()->where('title', 'Bring rope')->sole();
        $this->assertSame([$this->admin->id, TasksModel::query()->withoutGlobalScopes()->sole()->id], [$made->created_by_id, $made->task_id]);
    }
}
