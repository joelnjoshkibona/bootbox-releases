<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Platform\Modules\ModuleRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Tasks end to end through the API: registered, guarded by its permissions, scoped to the organization. */
class TasksTest extends TestCase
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
            'description' => 'Hello',
            'due_date' => '2030-01-15',
        ];
    }

    public function test_the_module_registers_itself(): void
    {
        $this->assertTrue(ModuleRegistry::isEnabled('Tasks'));
        $this->assertDatabaseHas('permissions', ['name' => 'Tasks.list']);
        // every menu entry its manifest declares is a row (a module that lives only as a tab declares none)
        foreach (MenusSeeder::entries(ModuleRegistry::get('Tasks')) as $entry) {
            $this->assertDatabaseHas('menus', ['module_route' => "module:Tasks:{$entry['url']}"]);
        }
    }

    /**
     * The rules of a new Task, one row each: both sides of every condition, and the value on the limit.
     * A row: what the create sends differently, the field it is refused on (null: it is saved), and the name of a
     * Task that is there already. A rule added to the module adds its rows here.
     */
    public static function newRecordCases(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'a name of 200 characters, the limit' => [['name' => str_repeat('a', 200)], null],
            'a name of 201 characters' => [['name' => str_repeat('a', 201)], 'name'],
            'a name another Task has' => [['name' => 'Taken'], 'name', 'Taken'],
            'a description of 5000 characters, the limit' => [['description' => str_repeat('a', 5000)], null],
            'a description of 5001 characters' => [['description' => str_repeat('a', 5001)], 'description'],
            'no location_id' => [['location_id' => null], 'location_id'],
        ];
    }

    #[DataProvider('newRecordCases')]
    public function test_a_new_record_follows_its_rules(array $sent, ?string $refusedOn, ?string $taken = null): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);
        if ($taken !== null) {
            $this->postJson('/api/tasks/create', ['name' => $taken, 'location_id' => $org->id] + $this->fields($org), $as)->assertCreated();
        }
        $fields = $this->fields($org);
        $before = TasksModel::query()->withoutGlobalScopes()->count();

        $answer = $this->postJson('/api/tasks/create', $sent + ['name' => 'A Task', 'location_id' => $org->id] + $fields, $as);

        $refusedOn === null ? $answer->assertCreated() : $answer->assertStatus(422)->assertJsonValidationErrors($refusedOn);
        // the result, not the message: one more record, or none
        $this->assertSame($before + ($refusedOn === null ? 1 : 0), TasksModel::query()->withoutGlobalScopes()->count());
    }

    public function test_an_owner_creates_lists_views_edits_and_deletes(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);

        $uuid = $this->postJson('/api/tasks/create', ['name' => 'First Task', 'is_admin' => true, 'location_id' => $org->id] + $this->fields($org), $as)
            ->assertCreated()->assertJsonPath('data.name', 'First Task')->json('data.uuid');

        $this->getJson('/api/tasks/list?filters[search][value]=First', $as)->assertOk()->assertJsonPath('data.data.0.uuid', $uuid);
        $csv = $this->get('/api/tasks/list/export?filters[search][value]=First', $as)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->streamedContent();
        $this->assertStringContainsString('First Task', $csv); // the list's view as a file
        $started = $this->post('/api/tasks/list/export', ['filters' => ['search' => ['value' => 'First']]], $as);
        if ($started->getStatusCode() === 202) { // POST: a run, made in the background (the queue runs it at once in tests), the same file
            $run = $this->getJson('/api/reports/runs/'.$started->json('data.uuid'), $as)->assertOk()->json('data');
            $this->assertSame('completed', $run['status'], (string) $run['error_message']);
            $this->assertSame($csv, $this->get("/api/reports/runs/{$run['uuid']}/download", $as)->assertOk()->streamedContent());
        } else { // no module keeps runs: the file at once
            $this->assertStringContainsString('First Task', $started->assertOk()->streamedContent());
        }
        $this->getJson("/api/tasks/{$uuid}/view", $as)->assertOk()->assertJsonPath('data.name', 'First Task');
        $this->putJson("/api/tasks/{$uuid}/edit", ['name' => 'Renamed'], $as)->assertOk()->assertJsonPath('data.name', 'Renamed');
        $this->getJson("/api/tasks/{$uuid}/activity", $as)->assertOk();
        $this->postJson('/api/tasks/bulk-action', ['action' => 'unknown', 'ids' => [$uuid]], $as)->assertStatus(422);
        $this->getJson("/api/tasks/{$uuid}/delete/check", $as)->assertOk()->assertJsonPath('data.can_delete', true);
        $this->deleteJson("/api/tasks/{$uuid}/delete", [], $as)->assertOk();
        $this->getJson("/api/tasks/{$uuid}/view", $as)->assertNotFound();
    }

    public function test_a_person_sees_only_the_locations_they_reach_and_another_organization_sees_nothing(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $arusha = $this->makeBranch($org, 'Arusha Branch');
        $moshi = $this->makeBranch($org, 'Moshi Branch');
        $owner = $this->as($this->makeUserIn($org, 'owner'), $org);
        $atArusha = $this->postJson('/api/tasks/create', ['name' => 'At Arusha', 'location_id' => $arusha->id] + $this->fields($org), $owner)->assertCreated()->json('data.uuid');
        $this->postJson('/api/tasks/create', ['name' => 'At Moshi', 'location_id' => $moshi->id] + $this->fields($org), $owner)->assertCreated();

        // An admin placed at Moshi sees Moshi's rows only, cannot open Arusha's and cannot create there
        $atMoshi = $this->as($this->makeUserIn($org, 'admin', [], $moshi), $org);
        $this->getJson('/api/tasks/list', $atMoshi)->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.name', 'At Moshi');
        $this->getJson("/api/tasks/{$atArusha}/view", $atMoshi)->assertNotFound();
        $this->postJson('/api/tasks/create', ['name' => 'Nope', 'location_id' => $arusha->id] + $this->fields($org), $atMoshi)->assertStatus(422)->assertJsonValidationErrors('location_id');

        $other = $this->makeOrganization('Pwani Agro');
        $theirs = $this->as($this->makeUserIn($other, 'owner'), $other);
        $this->getJson('/api/tasks/list', $theirs)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson("/api/tasks/{$atArusha}/view", $theirs)->assertNotFound();
    }

    /** A record of another organization is not one of ours to point at: it is refused, and nothing is saved. */
    public function test_a_related_record_of_another_organization_is_refused(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Pwani Agro');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);
        $fields = $this->fields($org);
        $theirs = [
            'assignee_id' => $this->makeUserIn($other, 'viewer')->id,
            'location_id' => $other->id,
        ];
        $before = TasksModel::query()->withoutGlobalScopes()->count();

        foreach ($theirs as $field => $id) {
            $this->postJson('/api/tasks/create', [$field => $id] + ['name' => 'A Task', 'location_id' => $org->id] + $fields, $as)->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $this->assertSame($before, TasksModel::query()->withoutGlobalScopes()->count());
    }
}
