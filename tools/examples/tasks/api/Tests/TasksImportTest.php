<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The example's own check of its import block: its labels map a file by themselves, a status by its label, an
 * assignee by email, a location by code, an existing task updated by name.
 */
class TasksImportTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_file_of_tasks_is_imported_through_the_import_block(): void
    {
        Storage::fake('local');
        $org = $this->makeOrganization('Kilima Retail');
        $branch = CurrentOrganization::instance()->outside(fn () => LocationsModel::factory()->create(['name' => 'Arusha Branch', 'code' => 'ARU', 'parent_id' => $org->id]));
        $amina = $this->makeMember($org, 'owner', userAttributes: ['email' => 'amina@kilima.test']);
        $as = $this->asMember($amina, $org);
        CurrentOrganization::instance()->run($org, fn () => TasksModel::factory()->create(['name' => 'Count the shelves', 'location_id' => $branch->id]));

        $file = UploadedFile::fake()->createWithContent('tasks.csv', "Name,Status,Due,Assignee,Location\nCount the shelves,Done,,,ARU\nOrder bags,In progress,2026-12-20,amina@kilima.test,ARU\n");
        $read = $this->post('/api/imports/Tasks/read', ['file' => $file], $as)->assertOk()->json('data');
        $mapping = ['Name' => 'name', 'Status' => 'task_status_id', 'Due' => 'due_date', 'Assignee' => 'assignee_id', 'Location' => 'location_id'];
        $this->assertSame($mapping, $read['mapping']);

        $plan = ['token' => $read['token'], 'mapping' => $mapping, 'exists' => 'update', 'wrong' => 'nothing'];
        $this->postJson('/api/imports/Tasks/check', $plan, $as)->assertOk()->assertJsonPath('data.new', 1)->assertJsonPath('data.existing', 1)->assertJsonPath('data.wrong', 0);
        $run = $this->postJson('/api/imports/Tasks/start', $plan, $as)->assertStatus(202)->json('data');
        $this->getJson("/api/reports/runs/{$run['uuid']}", $as)->assertOk()->assertJsonPath('data.status', 'completed');

        CurrentOrganization::instance()->run($org, function () use ($amina) {
            $code = fn (string $name) => DB::table('tasks')->join('task_statuses', 'task_statuses.id', '=', 'tasks.task_status_id')->where('tasks.name', $name)->value('task_statuses.code');
            $this->assertSame('done', $code('Count the shelves')); // updated by its Status label
            $bags = TasksModel::query()->where('name', 'Order bags')->firstOrFail();
            $this->assertSame([$amina->id, '2026-12-20', 'doing'], [(int) $bags->assignee_id, $bags->due_date->format('Y-m-d'), $code('Order bags')]);
        });
    }
}
