<?php

namespace App\Modules\Custom\Work\TaskNotes\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Platform\Modules\ModuleRegistry;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** TaskNotes end to end through the API: registered, guarded by its permissions, scoped to the organization. */
class TaskNotesTest extends TestCase
{
    use WorksInOrganizations;

    /** Headers for $user in $org; each user signs in afresh (the test client keeps the last one otherwise). */
    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $org);
    }

    /** A record's fields beyond its name, in $org: what every create here sends (related records are made there). */
    private function fields($org): array
    {
        return [
            'body' => 'Hello',
            'task_id' => TasksModel::factory()->create(['organization_id' => $org->id, 'location_id' => $org->id])->id,
        ];
    }

    public function test_the_module_registers_itself(): void
    {
        $this->assertTrue(ModuleRegistry::isEnabled('TaskNotes'));
        $this->assertDatabaseHas('permissions', ['name' => 'TaskNotes.list']);
        // every menu entry its manifest declares is a row (a module that lives only as a tab declares none)
        foreach (MenusSeeder::entries(ModuleRegistry::get('TaskNotes')) as $entry) {
            $this->assertDatabaseHas('menus', ['module_route' => "module:TaskNotes:{$entry['url']}"]);
        }
    }

    public function test_an_owner_creates_lists_views_edits_and_deletes(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);

        $uuid = $this->postJson('/api/task-notes/create', ['title' => 'First Task note', 'is_admin' => true] + $this->fields($org), $as)
            ->assertCreated()->assertJsonPath('data.title', 'First Task note')->json('data.uuid');
        $this->postJson('/api/task-notes/create', ['title' => ''] + $this->fields($org), $as)->assertStatus(422)->assertJsonValidationErrors('title');

        $this->getJson('/api/task-notes/list?filters[search][value]=First', $as)->assertOk()->assertJsonPath('data.data.0.uuid', $uuid);
        $csv = $this->get('/api/task-notes/list/export?filters[search][value]=First', $as)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->streamedContent();
        $this->assertStringContainsString('First Task note', $csv); // the list's view as a file
        $started = $this->post('/api/task-notes/list/export', ['filters' => ['search' => ['value' => 'First']]], $as);
        if ($started->getStatusCode() === 202) { // POST: a run, made in the background (the queue runs it at once in tests), the same file
            $run = $this->getJson('/api/reports/runs/'.$started->json('data.uuid'), $as)->assertOk()->json('data');
            $this->assertSame('completed', $run['status'], (string) $run['error_message']);
            $this->assertSame($csv, $this->get("/api/reports/runs/{$run['uuid']}/download", $as)->assertOk()->streamedContent());
        } else { // no module keeps runs: the file at once
            $this->assertStringContainsString('First Task note', $started->assertOk()->streamedContent());
        }
        $this->getJson("/api/task-notes/{$uuid}/view", $as)->assertOk()->assertJsonPath('data.title', 'First Task note');
        $this->putJson("/api/task-notes/{$uuid}/edit", ['title' => 'Renamed'], $as)->assertOk()->assertJsonPath('data.title', 'Renamed');
        $this->getJson("/api/task-notes/{$uuid}/activity", $as)->assertOk();
        $this->postJson('/api/task-notes/bulk-action', ['action' => 'unknown', 'ids' => [$uuid]], $as)->assertStatus(422);
        $this->getJson("/api/task-notes/{$uuid}/delete/check", $as)->assertOk()->assertJsonPath('data.can_delete', true);
        $this->deleteJson("/api/task-notes/{$uuid}/delete", [], $as)->assertOk();
        $this->getJson("/api/task-notes/{$uuid}/view", $as)->assertNotFound();
    }

    public function test_a_viewer_is_refused_and_another_organization_sees_nothing(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $viewer = $this->makeUserIn($org, 'viewer');
        $uuid = $this->postJson('/api/task-notes/create', ['title' => 'Private'] + $this->fields($org), $this->as($this->makeUserIn($org, 'owner'), $org))->assertCreated()->json('data.uuid');

        $this->postJson('/api/task-notes/create', ['title' => 'Nope'], $this->as($viewer, $org))->assertForbidden();

        $other = $this->makeOrganization('Pwani Agro');
        $theirs = $this->as($this->makeUserIn($other, 'owner'), $other);
        $this->getJson('/api/task-notes/list', $theirs)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson("/api/task-notes/{$uuid}/view", $theirs)->assertNotFound();
    }
}
