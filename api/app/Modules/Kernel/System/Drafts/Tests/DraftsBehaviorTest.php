<?php

namespace App\Modules\Kernel\System\Drafts\Tests;

use App\Modules\Kernel\System\Drafts\DraftsModel;
use App\Modules\Kernel\System\Drafts\DraftsService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Drafts started as a feature of the generated forms and are now what every hand-written create/edit modal leans
 * on (FRONTEND useFormDraft()). The module is fully generic -- any `module` string, no registry -- so the whole
 * contract is these rules, and a regression in any of them shows up as lost or leaked user input:
 *
 *  - a draft belongs to one user (find, list and discard never see another user's);
 *  - saving, finding and listing need the module's own `.create` / `.edit` permission;
 *  - one row per (user, module, group, type, key) slot: a second save replaces the payload;
 *  - a create context can hold many drafts, an edit draft is one per record;
 *  - a draft lives 14 days from its LAST save, then disappears from every read and is pruned.
 *
 * DraftsInlineContextTest covers the create-context slot split.
 *
 * @see DraftsService
 */
class DraftsBehaviorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function params(string $key = 'k1', string $type = 'create', string $module = 'Countries'): array
    {
        return ['module' => $module, 'module_group' => 'Core', 'form_type' => $type, 'record_key' => $key];
    }

    private function save(array $params, array $payload = ['name' => 'x']): string
    {
        $response = $this->postJson('/api/drafts/save', $params + ['payload' => $payload]);
        $response->assertOk();

        return $response->json('data.uuid');
    }

    private function find(array $params)
    {
        return $this->getJson('/api/drafts/find?'.http_build_query($params));
    }

    private function forContext(string $module = 'Countries')
    {
        return $this->getJson('/api/drafts/for-context?'.http_build_query(['module' => $module, 'module_group' => 'Core']));
    }

    private function draftOfAnotherUser(array $overrides = []): DraftsModel
    {
        // uuid is a DB-generated default: it reads back null until the row is reloaded.
        $draft = DraftsModel::create($overrides + [
            'user_id' => UsersModel::DEVELOPER + 1000,
            'module' => 'Countries',
            'module_group' => 'Core',
            'form_type' => 'create',
            'record_key' => 'someone-elses',
            'payload' => ['name' => 'private'],
            'expires_at' => now()->addDays(3),
        ]);

        return $draft->refresh();
    }

    public function test_a_second_save_of_the_same_slot_replaces_the_payload_and_keeps_one_row(): void
    {
        $first = $this->save($this->params('slot'), ['name' => 'first']);
        $second = $this->save($this->params('slot'), ['name' => 'second']);

        $this->assertSame($first, $second, 'the slot is upserted, not duplicated');
        $this->assertSame(1, DraftsModel::where('record_key', 'slot')->count());
        $this->assertSame('second', $this->find($this->params('slot'))->json('data.payload.name'));
    }

    public function test_a_create_context_holds_many_drafts_and_an_edit_draft_is_one_per_record(): void
    {
        $this->save($this->params('a'), ['name' => 'A']);
        $this->save($this->params('b'), ['name' => 'B']);
        $this->save($this->params('record-1', 'edit'), ['name' => 'edit 1']);
        $this->save($this->params('record-2', 'edit'), ['name' => 'edit 2']);

        $this->assertSame('A', $this->find($this->params('a'))->json('data.payload.name'));
        $this->assertSame('B', $this->find($this->params('b'))->json('data.payload.name'));
        $this->assertSame('edit 1', $this->find($this->params('record-1', 'edit'))->json('data.payload.name'));
        $this->assertSame('edit 2', $this->find($this->params('record-2', 'edit'))->json('data.payload.name'));
    }

    public function test_for_context_lists_only_this_contexts_create_drafts_newest_first_without_their_payload(): void
    {
        $this->needsModule('Wards'); // its rows are the example
        $older = $this->save($this->params('older'));
        $newer = $this->save($this->params('newer'));
        $this->save($this->params('rec', 'edit'));             // an edit draft is not part of a create context
        $this->save($this->params('elsewhere', 'create', 'Wards')); // nor is another module's

        DraftsModel::where('uuid', $older)->update(['updated_at' => now()->subHour()]);

        $listed = $this->forContext()->assertOk()->json('data');

        $this->assertSame([$newer, $older], array_column($listed, 'uuid'));
        $this->assertSame(['uuid', 'record_key', 'title', 'updated_at'], array_keys($listed[0]), 'the picker never needs (or gets) the payload');
    }

    public function test_a_user_never_finds_lists_or_discards_another_users_draft(): void
    {
        $theirs = $this->draftOfAnotherUser();
        $this->assertNotEmpty($theirs->uuid, 'the fixture needs a real uuid or every assertion below is vacuous');

        $this->assertNull($this->find($this->params('someone-elses'))->json('data'));
        $this->assertNotContains($theirs->uuid, array_column($this->forContext()->json('data'), 'uuid'));

        $this->deleteJson("/api/drafts/{$theirs->uuid}")->assertOk()->assertJsonPath('data.deleted', false);
        $this->assertNotNull(DraftsModel::where('uuid', $theirs->uuid)->first(), 'their draft must survive');
    }

    public function test_discard_removes_your_own_draft(): void
    {
        $uuid = $this->save($this->params('mine'));

        $this->deleteJson("/api/drafts/{$uuid}")->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertNull($this->find($this->params('mine'))->json('data'));
    }

    public function test_a_draft_lives_fourteen_days_from_its_last_save(): void
    {
        $uuid = $this->save($this->params('ttl'));
        $draft = DraftsModel::where('uuid', $uuid)->first();

        $this->assertEqualsWithDelta(now()->addDays(DraftsService::TTL_DAYS)->timestamp, $draft->expires_at->timestamp, 60);

        // Past its expiry it vanishes from every read...
        DraftsModel::where('uuid', $uuid)->update(['expires_at' => now()->subMinute()]);
        $this->assertNull($this->find($this->params('ttl'))->json('data'));
        $this->assertNotContains($uuid, array_column($this->forContext()->json('data'), 'uuid'));

        // ...and saving again is what keeps a draft alive: the window slides.
        $this->save($this->params('ttl'), ['name' => 'revived']);
        $this->assertSame('revived', $this->find($this->params('ttl'))->json('data.payload.name'));
        $this->assertEqualsWithDelta(
            now()->addDays(DraftsService::TTL_DAYS)->timestamp,
            DraftsModel::where('uuid', $uuid)->first()->expires_at->timestamp,
            60
        );
    }

    public function test_prune_deletes_expired_drafts_and_only_those(): void
    {
        $expired = $this->save($this->params('expired'));
        $live = $this->save($this->params('live'));
        DraftsModel::where('uuid', $expired)->update(['expires_at' => now()->subDay()]);

        $this->artisan('drafts:prune')->assertExitCode(0);

        $this->assertNull(DraftsModel::where('uuid', $expired)->first());
        $this->assertNotNull(DraftsModel::where('uuid', $live)->first());
    }

    public function test_saving_needs_the_modules_own_create_or_edit_permission(): void
    {
        // A user with no roles has none of Countries.create / Countries.edit.
        Sanctum::actingAs(UsersModel::factory()->create());

        $this->postJson('/api/drafts/save', $this->params('p') + ['payload' => ['name' => 'x']])
            ->assertStatus(403);
        $this->postJson('/api/drafts/save', $this->params('p', 'edit') + ['payload' => ['name' => 'x']])
            ->assertStatus(403);
        $this->find($this->params('p'))->assertStatus(403);
        $this->forContext()->assertStatus(403);
        $this->assertSame(0, DraftsModel::where('record_key', 'p')->count(), 'a refused save must write nothing');
    }

    public function test_an_empty_payload_is_refused_so_a_form_must_not_send_one(): void
    {
        // useFormDraft() never saves a pristine form; this pins the reason.
        $this->postJson('/api/drafts/save', $this->params('empty') + ['payload' => []])->assertStatus(422);
    }

    public function test_a_draft_title_is_stored_and_returned_by_every_listing(): void
    {
        $params = $this->params('k-title');
        $this->postJson('/api/drafts/save', $params + ['payload' => ['name' => 'Arusha'], 'title' => 'Arusha Branch'])->assertOk();

        $this->find($params)->assertOk()->assertJsonPath('data.title', 'Arusha Branch');
        $this->assertSame('Arusha Branch', collect($this->forContext()->json('data'))->firstWhere('record_key', 'k-title')['title']);
        $this->assertSame('Arusha Branch', collect($this->getJson('/api/drafts')->json('data.drafts'))->firstWhere('record_key', 'k-title')['title']);

        // Saving again without a title clears it, like the payload is replaced.
        $this->save($params);
        $this->find($params)->assertJsonPath('data.title', null);
    }
}
