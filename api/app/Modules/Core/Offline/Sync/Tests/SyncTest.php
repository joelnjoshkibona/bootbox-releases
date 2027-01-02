<?php

namespace App\Modules\Core\Offline\Sync\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Str;
use Tests\Support\SyncProbe\ProbeNotesModel;
use Tests\Support\SyncProbe\WorksWithSync;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Sync mode on the API: the changes feed and the push of a phone's queue. */
class SyncTest extends TestCase
{
    use WorksInOrganizations, WorksWithSync;

    private LocationsModel $org;

    private LocationsModel $arusha;

    private LocationsModel $moshi;

    private UsersModel $writer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSync();
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->arusha = $this->makeBranch($this->org, 'Arusha Branch');
        $this->moshi = $this->makeBranch($this->org, 'Moshi Branch');
        $role = $this->makeCustomRole($this->org, 'Note taker', ['ProbeNotes.list', 'ProbeNotes.create', 'ProbeNotes.edit', 'ProbeNotes.delete']);
        $this->writer = $this->makeUserIn($this->org, 'viewer', [$role], $this->org);
    }

    protected function tearDown(): void
    {
        $this->tearDownSync();
        parent::tearDown();
    }

    private function as(UsersModel $user, ?LocationsModel $org = null): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $org ?? $this->org);
    }

    private function note(string $name, ?LocationsModel $at = null, ?LocationsModel $org = null): ProbeNotesModel
    {
        $org ??= $this->org;

        return CurrentOrganization::instance()->run($org, fn () => ProbeNotesModel::query()->create(['name' => $name, 'location_id' => ($at ?? $org)->id])->fresh());
    }

    private function push(array $changes, ?UsersModel $as = null): array
    {
        return $this->postJson('/api/sync/push', ['changes' => $changes], $this->as($as ?? $this->writer))->assertOk()->json('data.results');
    }

    public function test_the_feed_pages_through_changes_with_a_cursor_and_includes_deletions(): void
    {
        foreach (range(1, 5) as $i) {
            $this->note("Note {$i}");
        }
        $first = $this->getJson('/api/sync/changes?limit=3', $this->as($this->writer))->assertOk()->json('data');
        $this->assertCount(3, $first['changes']);
        $this->assertTrue($first['has_more']);
        $this->assertSame(['ProbeNotes', 'upsert', 1], [$first['changes'][0]['module'], $first['changes'][0]['op'], $first['changes'][0]['version']]);

        $rest = $this->getJson('/api/sync/changes?limit=3&since='.urlencode($first['cursor']), $this->as($this->writer))->assertOk()->json('data');
        $this->assertSame(['Note 4', 'Note 5'], array_column(array_column($rest['changes'], 'record'), 'name'));
        $this->assertFalse($rest['has_more']);

        $this->travel(1)->seconds();
        ProbeNotesModel::query()->withoutGlobalScopes()->where('name', 'Note 2')->first()->delete();
        $after = $this->getJson('/api/sync/changes?since='.urlencode($rest['cursor']), $this->as($this->writer))->assertOk()->json('data.changes');
        $this->assertSame([['delete', null]], array_map(fn ($c) => [$c['op'], $c['record']], $after));
        $this->getJson('/api/sync/changes?since=nonsense', $this->as($this->writer))->assertStatus(422);
    }

    public function test_the_feed_keeps_to_the_organization_the_users_locations_and_their_permission(): void
    {
        $this->note('At the top', $this->org);
        $this->note('In Arusha', $this->arusha);
        $this->note('In Moshi', $this->moshi);
        $other = $this->makeOrganization('Pwani Agro');
        $this->note('Elsewhere', null, $other);

        $all = array_column(array_column($this->getJson('/api/sync/changes', $this->as($this->writer))->json('data.changes'), 'record'), 'name');
        $this->assertEqualsCanonicalizing(['At the top', 'In Arusha', 'In Moshi'], $all);

        $role = $this->makeCustomRole($this->org, 'Arusha notes', ['ProbeNotes.list']);
        $branchUser = $this->makeUserIn($this->org, 'viewer', [$role], $this->arusha);
        $mine = array_column(array_column($this->getJson('/api/sync/changes', $this->as($branchUser))->json('data.changes'), 'record'), 'name');
        $this->assertSame(['In Arusha'], $mine);

        $this->assertSame([], $this->getJson('/api/sync/changes', $this->as($this->makeUserIn($this->org, 'viewer')))->json('data.changes'), 'no ProbeNotes.list, nothing');
    }

    public function test_a_change_is_applied_once_through_the_modules_services(): void
    {
        $id = (string) Str::ulid();
        $change = ['key' => 'k-1', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => $id, 'record' => ['name' => 'Made on the phone', 'is_admin' => true]];

        $first = $this->push([$change]);
        $this->assertSame('done', $first[0]['status']);
        $this->assertSame([$id, 'Made on the phone', 1], [$first[0]['record']['uuid'], $first[0]['record']['name'], $first[0]['record']['version']]);

        $again = $this->push([$change]);
        $this->assertSameIgnoringKeyOrder($first, $again, 'a resend gets the same answer');
        $this->assertSame(1, ProbeNotesModel::query()->withoutGlobalScopes()->count());

        $edited = $this->push([['key' => 'k-2', 'module' => 'ProbeNotes', 'op' => 'edit', 'id' => $id, 'record' => ['name' => 'Renamed'], 'version' => 1]]);
        $this->assertSame(['done', 'Renamed', 2], [$edited[0]['status'], $edited[0]['record']['name'], $edited[0]['record']['version']]);

        $gone = $this->push([['key' => 'k-3', 'module' => 'ProbeNotes', 'op' => 'delete', 'id' => $id, 'version' => 2]]);
        $this->assertSame('done', $gone[0]['status']);
        $this->assertSoftDeleted('probe_notes', ['uuid' => $id]);
    }

    public function test_a_create_from_a_form_opened_with_settings_is_checked_when_it_arrives(): void
    {
        $this->syncNotes(formContext: ['location_id' => 'Locations']);
        $lock = ['lock' => ['location_id' => $this->arusha->uuid]];

        $kept = $this->push([['key' => 'f-1', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'In Arusha', 'location_id' => $this->arusha->id], 'context' => $lock]]);
        $this->assertSame('done', $kept[0]['status']);
        $this->assertSame($this->arusha->id, (int) $kept[0]['record']['location_id']);

        $filled = $this->push([['key' => 'f-2', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'Left out'], 'context' => $lock]]);
        $this->assertSame([$this->arusha->id], [(int) $filled[0]['record']['location_id']], 'a fixed field the record left out takes its value');

        $changed = $this->push([['key' => 'f-3', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'Moved', 'location_id' => $this->moshi->id], 'context' => $lock]]);
        $this->assertSame('refused', $changed[0]['status']);
        $this->assertArrayHasKey('location_id', $changed[0]['errors']);

        $unseen = $this->push([['key' => 'f-4', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'Elsewhere'], 'context' => ['lock' => ['location_id' => (string) Str::uuid()]]]]);
        $this->assertSame('refused', $unseen[0]['status']);

        $unfixable = $this->push([['key' => 'f-5', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'Named'], 'context' => ['hide' => ['name' => 'Named']]]]);
        $this->assertSame('refused', $unfixable[0]['status']);
        $this->assertSame(2, ProbeNotesModel::query()->withoutGlobalScopes()->count());
    }

    public function test_a_stale_version_is_a_conflict_with_the_servers_copy(): void
    {
        $note = $this->note('Original');
        $note->update(['name' => 'Changed on the server']); // version 2

        $result = $this->push([['key' => 'c-1', 'module' => 'ProbeNotes', 'op' => 'edit', 'id' => $note->uuid, 'record' => ['name' => 'Changed on the phone'], 'version' => 1]]);
        $this->assertSame('conflict', $result[0]['status']);
        $this->assertSame(['Changed on the server', 2], [$result[0]['record']['name'], $result[0]['record']['version']]);
        $this->assertSame('Changed on the server', $note->fresh()->name, 'nothing is overwritten');

        $kept = $this->push([['key' => 'c-2', 'module' => 'ProbeNotes', 'op' => 'edit', 'id' => $note->uuid, 'record' => ['name' => 'Changed on the phone'], 'version' => 2]]);
        $this->assertSame(['done', 'Changed on the phone', 3], [$kept[0]['status'], $kept[0]['record']['name'], $kept[0]['record']['version']]);
    }

    public function test_a_change_without_permission_or_with_bad_data_is_refused_with_why(): void
    {
        $reader = $this->makeUserIn($this->org, 'viewer', [$this->makeCustomRole($this->org, 'Reader', ['ProbeNotes.list'])], $this->org);
        $refused = $this->push([['key' => 'r-1', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'Nope']]], $reader);
        $this->assertSame('refused', $refused[0]['status']);
        $this->assertStringContainsString('ProbeNotes.create', $refused[0]['reason']);

        $invalid = $this->push([['key' => 'r-2', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => str_repeat('x', 80)]]]);
        $this->assertSame('refused', $invalid[0]['status']);
        $this->assertArrayHasKey('name', $invalid[0]['errors']);

        $unknown = $this->push([['key' => 'r-3', 'module' => 'Ghosts', 'op' => 'create', 'id' => 'x', 'record' => []]]);
        $this->assertSame('refused', $unknown[0]['status']);
        $this->assertSame(0, ProbeNotesModel::query()->withoutGlobalScopes()->count());
    }

    public function test_an_action_of_a_module_that_declares_none_is_refused(): void // only declared actions run from the phone
    {
        $note = $this->note('Original');
        $result = $this->push([['key' => 'x-1', 'module' => 'ProbeNotes', 'op' => 'action', 'name' => 'close', 'id' => $note->uuid, 'version' => 1]]);
        $this->assertSame(['refused', 'ProbeNotes has no action close.'], [$result[0]['status'], $result[0]['reason']]);
    }

    public function test_changes_are_handled_in_order(): void
    {
        $id = (string) Str::ulid();
        $results = $this->push([
            ['key' => 'o-1', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => $id, 'record' => ['name' => 'One']],
            ['key' => 'o-2', 'module' => 'ProbeNotes', 'op' => 'edit', 'id' => $id, 'record' => ['name' => 'Two'], 'version' => 1],
            ['key' => 'o-3', 'module' => 'ProbeNotes', 'op' => 'edit', 'id' => $id, 'record' => ['name' => 'Three'], 'version' => 2],
        ]);
        $this->assertSame(['done', 'done', 'done'], array_column($results, 'status'));
        $this->assertSame(['Three', 3], [ProbeNotesModel::query()->withoutGlobalScopes()->where('uuid', $id)->value('name'), (int) ProbeNotesModel::query()->withoutGlobalScopes()->where('uuid', $id)->value('version')]);
    }

    public function test_a_record_made_on_the_phone_from_a_picker_arrives_before_the_one_that_points_at_it_by_its_uuid(): void
    {
        // the phone's queue, in the order the records were made: the supplier (from the delivery's picker), then the delivery
        $supplier = (string) Str::ulid();
        $delivery = (string) Str::ulid();
        $results = $this->push([
            ['key' => 'p-1', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => $supplier, 'record' => ['name' => 'Mbeya traders']],
            ['key' => 'p-2', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => $delivery, 'record' => ['name' => 'Twelve crates', 'parent_id' => $supplier]],
        ]);
        $this->assertSame(['done', 'done'], array_column($results, 'status'));
        $made = ProbeNotesModel::query()->withoutGlobalScopes()->where('uuid', $supplier)->value('id');
        $this->assertSame($made, (int) ProbeNotesModel::query()->withoutGlobalScopes()->where('uuid', $delivery)->value('parent_id'), 'the uuid became the supplier\'s id');
        $this->assertSame($made, (int) $results[1]['record']['parent_id'], 'and the phone gets it back with the id');

        // the other way round the link has nothing to point at yet: refused with why, nothing half made
        $late = (string) Str::ulid();
        $refused = $this->push([['key' => 'p-3', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'Too early', 'parent_id' => $late]]]);
        $this->assertSame('refused', $refused[0]['status']);
        $this->assertArrayHasKey('parent_id', $refused[0]['errors']);
    }

    public function test_keys_older_than_30_days_are_forgotten(): void
    {
        $this->push([['key' => 'old', 'module' => 'ProbeNotes', 'op' => 'create', 'id' => (string) Str::ulid(), 'record' => ['name' => 'Old']]]);
        $this->travel(31)->days();
        $this->artisan('sync:prune-keys')->assertExitCode(0);
        $this->assertDatabaseMissing('sync_keys', ['key' => 'old']);
    }

    public function test_reference_data_is_sent_read_only_narrowed_and_scoped(): void
    {
        $this->syncNotes([], ['Locations', 'Users']); // the probe points at them
        $colleague = $this->makeUserIn($this->org, 'viewer', [], $this->arusha, ['name' => 'Baraka Mushi']);
        $other = $this->makeOrganization('Pwani Agro');
        $stranger = $this->makeUserIn($other, 'owner', [], null, ['name' => 'Someone Else']);

        $changes = collect($this->getJson('/api/sync/changes', $this->as($this->writer))->assertOk()->json('data.changes'));
        $locations = $changes->where('module', 'Locations');
        $users = $changes->where('module', 'Users');
        $this->assertEqualsCanonicalizing(['Kilima Retail', 'Arusha Branch', 'Moshi Branch'], $locations->pluck('record.name')->all());
        $this->assertContains('Baraka Mushi', $users->pluck('record.name')->all());
        $this->assertNotContains('Someone Else', $users->pluck('record.name')->all(), 'another organization\'s users never reach this phone');
        $this->assertTrue($changes->whereIn('module', ['Locations', 'Users'])->every(fn ($c) => $c['readonly'] === true));
        foreach ($users as $u) {
            $this->assertSame([], array_diff(array_keys($u['record']), ['id', 'uuid', 'name', 'organization_id', 'location_id', 'parent_id', 'version']), 'a user is sent as a picker shows them: '.json_encode(array_keys($u['record'])));
        }
        $this->assertArrayNotHasKey('email', $users->first()['record']);

        // ?modules= names exactly what is wanted: reference data only when it is named itself
        $named = collect($this->getJson('/api/sync/changes?modules=ProbeNotes', $this->as($this->writer))->json('data.changes'))->pluck('module')->unique()->all();
        $this->assertNotContains('Users', $named);
        $this->assertSame(['Users'], collect($this->getJson('/api/sync/changes?modules=Users', $this->as($this->writer))->json('data.changes'))->pluck('module')->unique()->values()->all());

        // nothing for someone who may not list a module that names them
        $outsider = $this->makeUserIn($this->org, 'viewer', [], $this->org);
        $this->assertSame([], $this->getJson('/api/sync/changes', $this->as($outsider))->assertOk()->json('data.changes'));

        // a reference may ask for more than a picker shows (a document's catalog needs its items' prices)
        $this->syncNotes([], [['module' => 'Users', 'columns' => ['email']], 'Locations']);
        $wide = collect($this->getJson('/api/sync/changes', $this->as($this->writer))->json('data.changes'))->where('module', 'Users')->first();
        $this->assertArrayHasKey('email', $wide['record']);
        $this->syncNotes([], ['Locations', 'Users']);

        // read-only on the phone: a change to one is refused
        $result = $this->push([['key' => 'k-ref', 'module' => 'Users', 'op' => 'edit', 'id' => (string) $colleague->uuid, 'record' => ['name' => 'Changed'], 'version' => 1]]);
        $this->assertSame('refused', $result[0]['status']);
        $this->assertSame('Baraka Mushi', $colleague->fresh()->name);
    }
}
