<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Tasks on a phone in sync mode: a change made offline arrives once, and the feed sends it back. */
class TasksSyncTest extends TestCase
{
    use WorksInOrganizations;

    /** The offline record's fields beyond its name, in $org (related records are made there). */
    private function fields($org): array
    {
        return [
            'description' => 'Hello',
            'due_date' => '2030-01-15',
        ];
    }

    public function test_a_phone_pushes_a_new_record_once_and_reads_it_in_the_feed(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $id = (string) Str::ulid();
        $change = ['key' => 'phone-1', 'module' => 'Tasks', 'op' => 'create', 'id' => $id, 'record' => ['name' => 'Made offline', 'location_id' => $org->id] + $this->fields($org)];

        $this->postJson('/api/sync/push', ['changes' => [$change]], $as)->assertOk()->assertJsonPath('data.results.0.status', 'done');
        $this->postJson('/api/sync/push', ['changes' => [$change]], $as)->assertOk()->assertJsonPath('data.results.0.status', 'done');
        $this->assertSame(1, TasksModel::query()->count());

        $feed = $this->getJson('/api/sync/changes?modules=Tasks', $as)->assertOk()->json('data.changes');
        $this->assertSame([[$id, 'upsert', 1]], array_map(fn ($c) => [$c['id'], $c['op'], $c['version']], $feed));
    }
}
