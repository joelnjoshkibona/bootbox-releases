<?php

namespace App\Modules\Custom\Work\TaskNotes\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** A note's title is used once per task (`unique: [["task_id", "title"]]`); an edit is checked too. */
class TaskNotesUniqueTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_title_is_used_once_per_task(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        [$a, $b] = [TasksModel::factory()->create(['organization_id' => $org->id, 'location_id' => $org->id]), TasksModel::factory()->create(['organization_id' => $org->id, 'location_id' => $org->id])];

        $this->postJson('/api/task-notes/create', ['title' => 'Check the plan', 'task_id' => $a->id], $as)->assertCreated();
        $this->postJson('/api/task-notes/create', ['title' => 'Check the plan', 'task_id' => $a->id], $as)->assertStatus(422)->assertJsonValidationErrors(['title', 'task_id']);
        $other = $this->postJson('/api/task-notes/create', ['title' => 'Check the plan', 'task_id' => $b->id], $as)->assertCreated()->json('data.uuid');

        $this->putJson("/api/task-notes/{$other}/edit", ['task_id' => $a->id], $as)->assertStatus(422)->assertJsonValidationErrors('task_id'); // its own title counts
        $this->putJson("/api/task-notes/{$other}/edit", ['title' => 'Check the plan'], $as)->assertOk(); // itself
    }
}
