<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A record in a locked status is no longer edited (Done and Canceled are terminal, so locked by
 * default); its actions still run; an action records who changed the record. Hand-written for the example.
 */
class TasksLockedTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_done_task_is_not_edited_but_its_actions_run_and_record_who_changed_it(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');
        $as = $this->asUserIn($owner, $org);
        $uuid = $this->postJson('/api/tasks/create', ['name' => 'Inspect the roof', 'location_id' => $org->id], $as)->assertCreated()->json('data.uuid');

        // the statuses say which are locked: the terminal ones, by default
        $locked = collect($this->getJson('/api/workflow-statuses?workflow=task', $as)->assertOk()->json('data'))->where('locked', true)->pluck('code')->sort()->values()->all();
        $this->assertSame(['canceled', 'done'], $locked);

        // open: edited as usual
        $this->putJson("/api/tasks/{$uuid}/edit", ['name' => 'Inspect the roof again'], $as)->assertOk();

        // closed (an action: allowed), the record knows who changed it
        $this->postJson("/api/tasks/{$uuid}/close", [], $as)->assertOk();
        $this->assertSame($owner->id, (int) TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->value('updated_by_id'));
        $this->getJson("/api/tasks/{$uuid}/view", $as)->assertOk()->assertJsonPath('data.updater.name', $owner->name);

        // done: an edit is refused with the reason, and nothing changes
        $this->putJson("/api/tasks/{$uuid}/edit", ['name' => 'Renamed after closing'], $as)
            ->assertStatus(422)
            ->assertJsonPath('message', 'It is Done: it is no longer edited.');
        $this->assertSame('Inspect the roof again', TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->value('name'));

        // nor deleted: refused with the reason, and the task is still there
        $this->deleteJson("/api/tasks/{$uuid}/delete", [], $as)
            ->assertStatus(422)
            ->assertJsonPath('message', 'It is Done: it can no longer be deleted.');
        $this->assertNotNull(TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->first());

        // its other actions still run (Reassign is not an edit)
        $this->postJson("/api/tasks/{$uuid}/reassign", ['assignee_id' => $owner->id], $as)->assertOk();
    }
}
