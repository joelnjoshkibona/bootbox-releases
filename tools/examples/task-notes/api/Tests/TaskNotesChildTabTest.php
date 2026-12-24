<?php

namespace App\Modules\Custom\Work\TaskNotes\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** a task's Notes tab is the notes module's own list, scoped to that task, on the notes module's own routes. */
class TaskNotesChildTabTest extends TestCase
{
    use WorksInOrganizations;

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asMember($user, $org);
    }

    private function task($org): TasksModel
    {
        return TasksModel::factory()->create(['organization_id' => $org->id, 'location_id' => $org->id])->fresh(); // its uuid is the database's
    }

    public function test_a_tasks_tab_lists_creates_views_edits_and_deletes_only_its_own_notes(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        [$a, $b] = [$this->task($org), $this->task($org)];

        // Created under a task: the task is set by the route, whatever the body says about it
        $mine = $this->postJson("/api/tasks/{$a->uuid}/notes/create", ['title' => 'Count shelf 3'], $as)->assertCreated()->assertJsonPath('data.task_id', $a->id)->json('data.uuid');
        $this->postJson("/api/tasks/{$b->uuid}/notes/create", ['title' => 'Other task'], $as)->assertCreated();
        $this->postJson("/api/tasks/{$a->uuid}/notes/create", ['title' => 'Moved?', 'task_id' => $b->id], $as)->assertStatus(422)->assertJsonValidationErrors('task_id');

        $this->getJson("/api/tasks/{$a->uuid}/notes/list", $as)->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.uuid', $mine);
        $this->getJson("/api/tasks/{$a->uuid}/notes/{$mine}/view", $as)->assertOk()->assertJsonPath('data.title', 'Count shelf 3');
        $this->getJson("/api/tasks/{$b->uuid}/notes/{$mine}/view", $as)->assertNotFound();
        $this->putJson("/api/tasks/{$a->uuid}/notes/{$mine}/edit", ['title' => 'Count shelf 4'], $as)->assertOk()->assertJsonPath('data.task_id', $a->id);
        $this->putJson("/api/tasks/{$a->uuid}/notes/{$mine}/edit", ['task_id' => $b->id], $as)->assertStatus(422);
        $this->getJson("/api/tasks/{$a->uuid}/notes/{$mine}/delete/check", $as)->assertOk()->assertJsonPath('data.can_delete', true);
        $this->deleteJson("/api/tasks/{$b->uuid}/notes/{$mine}/delete", [], $as)->assertNotFound();
        $this->deleteJson("/api/tasks/{$a->uuid}/notes/{$mine}/delete", [], $as)->assertOk();
        $this->getJson("/api/tasks/{$a->uuid}/notes/list", $as)->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_another_organizations_task_and_the_childs_own_permissions_guard_the_tab(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $task = $this->task($org);
        $this->postJson("/api/tasks/{$task->uuid}/notes/create", ['title' => 'Mine'], $this->as($this->makeMember($org, 'owner'), $org))->assertCreated();

        $this->postJson("/api/tasks/{$task->uuid}/notes/create", ['title' => 'Nope'], $this->as($this->makeMember($org, 'viewer'), $org))->assertForbidden();

        $other = $this->makeOrganization('Pwani Agro');
        $this->getJson("/api/tasks/{$task->uuid}/notes/list", $this->as($this->makeMember($other, 'owner'), $other))->assertNotFound();
    }
}
