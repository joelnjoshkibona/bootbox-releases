<?php

namespace Tests\Feature\Local;

use App\Local\LocalModule;
use App\Local\Modules\OwnProbes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/../../Support/LocalProbes.php';

/**
 * Sync mode on the phone: a change made here is kept and queued; the server's answers and changes are taken in
 * (done, conflict, refused); the user decides a conflict (keep mine, use theirs) or a refusal (send again, throw away).
 */
class SyncQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['local.mode' => 'sync']);
    }

    private function save(array $record, ?string $id = null): array
    {
        return $this->postJson('/api/local/MadeUps/save', ['record' => $record, 'id' => $id])->assertSuccessful()->json('data');
    }

    private function outbox(): array
    {
        return $this->getJson('/api/local/sync/outbox')->assertOk()->json('data.changes');
    }

    private function answer(array $results): void
    {
        $this->postJson('/api/local/sync/results', ['results' => $results])->assertOk();
    }

    private function state(): array
    {
        return $this->getJson('/api/local/sync/state')->assertOk()->json('data');
    }

    private function local(string $id): ?array
    {
        return $this->getJson("/api/local/MadeUps/{$id}/view")->json('data');
    }

    private function server(string $id, string $name, int $version): array
    {
        return ['uuid' => $id, 'id' => 7, 'name' => $name, 'version' => $version];
    }

    public function test_a_module_with_its_own_table_takes_the_servers_copy_in_it_and_goes_back_to_it(): void
    {
        OwnProbes::$rows = [];
        $changes = fn (array $list, string $cursor) => $this->postJson('/api/local/sync/changes', ['cursor' => $cursor, 'changes' => $list])->assertOk();
        $changes([['module' => 'OwnProbes', 'id' => 'srv-1', 'op' => 'upsert', 'record' => $this->server('srv-1', 'From the server', 3)]], 'c1');
        $this->assertSame('From the server', OwnProbes::$rows['srv-1']['name'], 'the pull writes into its own table');
        $this->assertSame('From the server', $this->getJson('/api/local/OwnProbes/srv-1/view')->json('data.name'));

        $this->postJson('/api/local/OwnProbes/save', ['id' => 'srv-1', 'record' => ['name' => 'Mine, waiting']])->assertSuccessful();
        $changes([['module' => 'OwnProbes', 'id' => 'srv-1', 'op' => 'upsert', 'record' => $this->server('srv-1', 'Theirs', 4)]], 'c2');
        $this->assertSame('Mine, waiting', OwnProbes::$rows['srv-1']['name'], 'never over a change still waiting');

        $this->postJson('/api/local/sync/queue/'.$this->state()['waiting'][0]['ulid'].'/discard')->assertOk();
        $this->assertSame('From the server', OwnProbes::$rows['srv-1']['name'], 'a discarded change goes back to the server\'s copy');

        $this->postJson('/api/local/OwnProbes/srv-1/action', ['name' => 'close', 'changes' => ['status' => 'closed']])->assertSuccessful();
        $this->assertSame(['closed', 3], [OwnProbes::$rows['srv-1']['status'], OwnProbes::$rows['srv-1']['version']], 'an action lays its changes over its own row, on the server\'s version');

        $changes([['module' => 'OwnProbes', 'id' => 'srv-2', 'op' => 'upsert', 'record' => $this->server('srv-2', 'Second', 1)]], 'c3');
        $this->assertContains(['module' => 'OwnProbes', 'records' => 2], $this->state()['kept'], 'the Sync page counts its own table');
        $changes([['module' => 'OwnProbes', 'id' => 'srv-2', 'op' => 'delete', 'record' => null]], 'c4');
        $this->assertArrayNotHasKey('srv-2', OwnProbes::$rows);

        $this->postJson('/api/local/sync/forget')->assertOk();
        $this->assertSame([], OwnProbes::$rows, 'signing out empties it');
    }

    public function test_changes_are_queued_in_order_and_done_ones_take_the_servers_copy(): void
    {
        $task = $this->save(['name' => 'One']);
        $this->save(['name' => 'Two'], $task['uuid']);
        $box = $this->outbox();
        $this->assertSame([['create', null, 'One']], array_map(fn ($c) => [$c['op'], $c['version'], $c['record']['name']], $box), 'its edit waits for the version the server gives it');
        $this->assertCount(2, $this->state()['waiting']);

        $this->answer([['key' => $box[0]['key'], 'status' => 'done', 'record' => $this->server($task['uuid'], 'One', 1)]]);
        $this->assertSame([['edit', 1]], array_map(fn ($c) => [$c['op'], $c['version']], $this->outbox()), 'the next change builds on the new version');
        $this->assertSame('Two', $this->local($task['uuid'])['name'], 'mine still shows while it waits');

        $this->answer([['key' => $this->outbox()[0]['key'], 'status' => 'done', 'record' => $this->server($task['uuid'], 'Two', 2)]]);
        $this->assertSame([], $this->outbox());
        $this->assertSame([2, 7], [$this->local($task['uuid'])['version'], $this->local($task['uuid'])['id']]);
    }

    public function test_a_create_from_a_form_opened_with_settings_carries_them_to_the_server(): void
    {
        $context = ['lock' => ['location_id' => 'loc-uuid'], 'hide' => ['code' => 'T-1'], 'prefill' => ['name' => 'not sent'], 'disable' => ['x' => 'not sent']];
        $made = $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => 'Fixed'], 'context' => $context])->assertSuccessful()->json('data');
        $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => 'Renamed'], 'id' => $made['uuid'], 'context' => $context])->assertSuccessful();
        $this->save(['name' => 'Plain']);

        $box = $this->outbox();
        $this->assertSame(['lock' => ['location_id' => 'loc-uuid'], 'hide' => ['code' => 'T-1']], $box[0]['context'], 'only what the server checks');
        $this->answer([['key' => $box[0]['key'], 'status' => 'done', 'record' => $this->server($made['uuid'], 'Fixed', 1)]]);
        $box = $this->outbox();
        $this->assertArrayNotHasKey('context', $box[0], 'an edit carries none');
        $this->assertArrayNotHasKey('context', $box[1], 'nor a create from the plain form');
    }

    public function test_the_servers_changes_come_in_but_never_over_mine(): void
    {
        $mine = $this->save(['name' => 'Mine, waiting']);
        $this->postJson('/api/local/sync/changes', ['cursor' => 'c1', 'changes' => [
            ['module' => 'MadeUps', 'id' => 'srv-1', 'op' => 'upsert', 'record' => $this->server('srv-1', 'From the server', 3), 'version' => 3],
            ['module' => 'MadeUps', 'id' => $mine['uuid'], 'op' => 'upsert', 'record' => $this->server($mine['uuid'], 'Theirs', 4), 'version' => 4],
        ]])->assertOk()->assertJsonPath('data.applied', 1)->assertJsonPath('data.heard', [['module' => 'MadeUps', 'id' => 'srv-1', 'change' => 'created']]);
        $this->assertSame('From the server', $this->local('srv-1')['name']);
        $this->assertSame('Mine, waiting', $this->local($mine['uuid'])['name']);
        $this->assertSame('c1', $this->getJson('/api/local/sync/outbox')->json('data.cursor'));
        $this->assertNotNull($this->state()['last_synced_at']);

        $this->postJson('/api/local/sync/changes', ['cursor' => 'c2', 'changes' => [['module' => 'MadeUps', 'id' => 'srv-1', 'op' => 'delete', 'record' => null, 'version' => 3]]])
            ->assertOk()->assertJsonPath('data.heard', [['module' => 'MadeUps', 'id' => 'srv-1', 'change' => 'deleted']]); // the screens are told
        $this->assertNull($this->local('srv-1'));
    }

    public function test_a_record_made_from_a_pickers_create_row_is_sent_before_the_record_that_points_at_it(): void
    {
        // a delivery being made; its supplier picker makes the supplier, which the delivery then points at by its uuid
        $supplier = $this->save(['name' => 'Mbeya traders']);
        $delivery = $this->save(['name' => 'Twelve crates', 'parent_id' => $supplier['uuid']]);

        $box = $this->outbox();
        $this->assertSame([['create', $supplier['uuid']], ['create', $delivery['uuid']]], array_map(fn ($c) => [$c['op'], $c['id']], $box), 'the supplier goes first, in the same push');
        $this->assertSame($supplier['uuid'], $box[1]['record']['parent_id'], 'the link is the uuid: the server turns it into the id');

        // the server took the supplier (its id), then the delivery
        $this->answer([['key' => $box[0]['key'], 'status' => 'done', 'record' => $this->server($supplier['uuid'], 'Mbeya traders', 1)]]);
        $this->assertSame([[$delivery['uuid'], $supplier['uuid']]], array_map(fn ($c) => [$c['id'], $c['record']['parent_id']], $this->outbox()));
        $this->assertSame(7, $this->local($supplier['uuid'])['id']);
    }

    public function test_a_conflict_waits_for_the_person_keep_mine_sends_it_on_their_version(): void
    {
        $this->postJson('/api/local/sync/changes', ['cursor' => 'c1', 'changes' => [['module' => 'MadeUps', 'id' => 't1', 'op' => 'upsert', 'record' => $this->server('t1', 'Original', 1), 'version' => 1]]]);
        $this->save(['name' => 'Mine'], 't1');
        $this->save(['name' => 'Mine again'], 't1');
        [$first] = $this->outbox();
        $this->assertSame(1, $first['version']);

        $this->answer([['key' => $first['key'], 'status' => 'conflict', 'record' => $this->server('t1', 'Theirs', 2)]]);
        $this->assertSame([], $this->outbox(), 'the record\'s later change waits too');
        $conflict = $this->state()['conflicts'][0];
        $this->assertSame(['Mine', 'Theirs'], [$conflict['mine']['name'], $conflict['theirs']['name']]);

        $this->postJson("/api/local/sync/queue/{$conflict['ulid']}/keep-mine")->assertOk();
        $this->assertSame([['Mine', 2]], array_map(fn ($c) => [$c['record']['name'], $c['version']], $this->outbox()));
        $this->assertNotSame($first['key'], $this->outbox()[0]['key'], 'a new change for the server, so a new key');
    }

    public function test_use_theirs_drops_my_changes_to_that_record(): void
    {
        $this->postJson('/api/local/sync/changes', ['cursor' => 'c1', 'changes' => [['module' => 'MadeUps', 'id' => 't1', 'op' => 'upsert', 'record' => $this->server('t1', 'Original', 1), 'version' => 1]]]);
        $this->save(['name' => 'Mine'], 't1');
        $this->answer([['key' => $this->outbox()[0]['key'], 'status' => 'conflict', 'record' => $this->server('t1', 'Theirs', 2)]]);

        $this->postJson('/api/local/sync/queue/'.$this->state()['conflicts'][0]['ulid'].'/use-theirs')->assertOk();
        $this->assertSame(['Theirs', 2], [$this->local('t1')['name'], $this->local('t1')['version']]);
        $this->assertSame(0, DB::table('sync_queue')->count());
    }

    public function test_a_refused_change_is_sent_again_or_thrown_away(): void
    {
        $new = $this->save(['name' => 'Not allowed']);
        $this->answer([['key' => $this->outbox()[0]['key'], 'status' => 'refused', 'reason' => 'You may not create this record (Tasks.create).']]);
        $refused = $this->state()['refused'][0];
        $this->assertSame(['Not allowed', 'You may not create this record (Tasks.create).'], [$refused['title'], $refused['reason']]);
        $this->assertSame([], $this->outbox());

        $before = DB::table('sync_queue')->value('key');
        $this->postJson("/api/local/sync/queue/{$refused['ulid']}/retry")->assertOk();
        $this->assertCount(1, $this->outbox());
        $this->assertNotSame($before, $this->outbox()[0]['key']);
        $this->answer([['key' => $this->outbox()[0]['key'], 'status' => 'refused', 'reason' => 'Still no.']]);

        $this->postJson("/api/local/sync/queue/{$refused['ulid']}/discard")->assertOk();
        $this->assertNull($this->local($new['uuid']), 'the server never had it, so it goes');

        $this->postJson('/api/local/sync/changes', ['cursor' => 'c1', 'changes' => [['module' => 'MadeUps', 'id' => 't1', 'op' => 'upsert', 'record' => $this->server('t1', 'Original', 1), 'version' => 1]]]);
        $this->save(['name' => 'Renamed'], 't1');
        $this->answer([['key' => $this->outbox()[0]['key'], 'status' => 'refused', 'reason' => 'No.']]);
        $this->postJson('/api/local/sync/queue/'.$this->state()['refused'][0]['ulid'].'/discard')->assertOk();
        $this->assertSame('Original', $this->local('t1')['name'], 'back to the server\'s copy');
    }

    public function test_a_delete_is_queued_on_the_version_it_deleted(): void
    {
        $this->postJson('/api/local/sync/changes', ['cursor' => 'c1', 'changes' => [['module' => 'MadeUps', 'id' => 't1', 'op' => 'upsert', 'record' => $this->server('t1', 'Original', 3), 'version' => 3]]]);
        $this->deleteJson('/api/local/MadeUps/t1/delete')->assertOk();
        $this->assertNull($this->local('t1'));
        $this->assertSame([['delete', 't1', 3]], array_map(fn ($c) => [$c['op'], $c['id'], $c['version']], $this->outbox()));
        $this->answer([['key' => $this->outbox()[0]['key'], 'status' => 'done', 'record' => null]]);
        $this->assertSame(0, DB::table('local_records')->count());
    }

    public function test_a_waiting_change_is_named_by_its_module_s_label_column(): void
    {
        // found rebuilding the V1 demo: a quote (named by its description) waited as "New in Quotes: 01m80g…"
        if (! class_exists('App\\Local\\Modules\\Quotes')) {
            class_alias(get_class(new class implements LocalModule
            {
                public const LABEL = 'description';

                public function rules(string $op): array
                {
                    return ['description' => ['required', 'string']];
                }

                public function saving(array $record, string $op): array
                {
                    return $record;
                }
            }), 'App\\Local\\Modules\\Quotes');
        }
        $this->postJson('/api/local/Quotes/save', ['record' => ['description' => 'Paint for the front office']])->assertSuccessful();
        $this->assertSame('Paint for the front office', $this->state()['waiting'][0]['title']);
    }

    public function test_an_action_shows_at_once_and_is_queued_with_its_name_and_input(): void
    {
        $this->postJson('/api/local/sync/changes', ['cursor' => 'c1', 'changes' => [['module' => 'MadeUps', 'id' => 't1', 'op' => 'upsert', 'record' => $this->server('t1', 'Original', 4) + ['status_id' => 1], 'version' => 4]]]);
        $this->postJson('/api/local/MadeUps/t1/action', ['name' => 'close', 'changes' => ['status_id' => 9], 'input' => ['note' => 'Done today']])->assertOk()->assertJsonPath('data.status_id', 9);
        $this->assertSame(9, $this->local('t1')['status_id']); // the phone shows it at once
        $this->assertSame(4, $this->local('t1')['version']); // sync mode: the version stays the server's
        $this->assertSame([['action', 't1', 4, 'close', ['note' => 'Done today']]], array_map(fn ($c) => [$c['op'], $c['id'], $c['version'], $c['name'], $c['input']], $this->outbox()));
        $this->assertArrayNotHasKey('record', $this->outbox()[0]);
        $this->assertSame('Original', $this->state()['waiting'][0]['title']); // named by its record, not the action

        $this->answer([['key' => $this->outbox()[0]['key'], 'status' => 'done', 'record' => $this->server('t1', 'Original', 5) + ['status_id' => 9]]]);
        $this->assertSame([], $this->outbox());
        $this->assertSame(5, $this->local('t1')['version']);
    }

    public function test_on_the_phone_an_action_applies_and_counts_the_version(): void // in on-the-phone mode
    {
        config(['local.mode' => 'phone']);
        $id = $this->save(['name' => 'Kept here'])['uuid'];
        $this->postJson("/api/local/MadeUps/{$id}/action", ['name' => 'close', 'changes' => ['status_id' => 9]])->assertOk();
        $this->assertSame([9, 2], [$this->local($id)['status_id'], $this->local($id)['version']]);
        $this->assertSame(0, DB::table('sync_queue')->count());
        $this->postJson('/api/local/MadeUps/nobody/action', ['name' => 'close'])->assertNotFound();
    }

    public function test_signing_out_forgets_the_phones_copy(): void
    {
        $this->save(['name' => 'Gone after sign-out']);
        $this->postJson('/api/local/sync/forget')->assertOk();
        $this->assertSame([0, 0], [DB::table('local_records')->count(), DB::table('sync_queue')->count()]);
    }

    public function test_reference_data_is_kept_read_only_and_a_fresh_copy_forgets_it(): void
    {
        $this->postJson('/api/local/sync/changes', ['cursor' => 'c1', 'changes' => [
            ['module' => 'Locations', 'id' => 'loc-1', 'op' => 'upsert', 'record' => ['id' => 1, 'uuid' => 'loc-1', 'name' => 'Kilima Retail', 'version' => 1], 'version' => 1, 'readonly' => true],
            ['module' => 'Users', 'id' => 'u-1', 'op' => 'upsert', 'record' => ['id' => 3, 'uuid' => 'u-1', 'name' => 'Amina Juma', 'version' => 1], 'version' => 1, 'readonly' => true],
        ]])->assertOk();

        $names = array_column($this->getJson('/api/local/Locations/list')->assertOk()->json('data.data'), 'name');
        $this->assertSame(['Kilima Retail'], $names, 'a picker finds it offline');
        $this->postJson('/api/local/Users/save', ['record' => ['name' => 'Changed'], 'id' => 'u-1'])->assertStatus(409);
        $this->deleteJson('/api/local/Locations/loc-1/delete')->assertStatus(409);
        $this->assertSame([], $this->state()['waiting'], 'nothing is queued for a read-only module');
        $this->save(['name' => 'Mine']); // a sync module is still written as before

        $this->postJson('/api/local/sync/forget')->assertOk();
        $this->assertSame([], $this->getJson('/api/local/Locations/list')->json('data.data'));
        $this->postJson('/api/local/Users/save', ['record' => ['name' => 'Anyone']])->assertSuccessful(); // nothing is read-only before the next sync says so
    }
}
