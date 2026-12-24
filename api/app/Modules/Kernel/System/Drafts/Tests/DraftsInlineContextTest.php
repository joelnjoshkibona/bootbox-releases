<?php

namespace App\Modules\Kernel\System\Drafts\Tests;

use App\Modules\Kernel\System\Drafts\DraftsService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A create-type draft used to be scoped to just (user, module, module_group)
 * -- app(DraftsService::class)->save()/find() unconditionally forced record_key to
 * NEW_RECORD_KEY for every create draft, ignoring whatever the frontend
 * sent. That collapsed a module's own standalone /create page draft and any
 * "+ Add New" quick-create popup nested inside a DIFFERENT form (e.g.
 * quick-adding a Location while filling out the Users create form) onto the
 * exact same row: opening one silently surfaced the other's in-progress
 * draft, and autosaving from either silently overwrote the other's data.
 *
 * Fixed by respecting a caller-supplied `record_key` for create drafts too,
 * falling back to NEW_RECORD_KEY only when none is given -- the generator
 * now threads a `draftContext` prop into every generated CreateForm
 * (default null == unset == the primary/standalone slot), and
 * api-select-inline.stub's nested "+ Add New" embed always passes
 * `inline-{fieldKey}` so it gets its own slot.
 *
 * @see app(DraftsService::class)->save()
 * @see app(DraftsService::class)->find()
 */
class DraftsInlineContextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function baseParams(?string $recordKey = null): array
    {
        return array_filter([
            'module' => 'Locations',
            'module_group' => 'Core',
            'form_type' => 'create',
            'record_key' => $recordKey,
        ], fn ($v) => $v !== null);
    }

    public function test_primary_create_draft_still_uses_new_record_key_when_no_context_given(): void
    {
        $save = $this->postJson('/api/drafts/save', $this->baseParams() + ['payload' => ['name' => 'Primary draft']]);
        $save->assertOk();

        $find = $this->getJson('/api/drafts/find?'.http_build_query($this->baseParams()));
        $find->assertOk();
        $this->assertSame('Primary draft', $find->json('data.payload.name'));
    }

    public function test_inline_quick_create_draft_gets_its_own_slot_not_shared_with_the_primary_one(): void
    {
        // Primary /locations/create page has an in-progress draft.
        $this->postJson('/api/drafts/save', $this->baseParams() + ['payload' => ['name' => 'Standalone page draft']])
            ->assertOk();

        // A "+ Add New" Location popup nested inside a different form (e.g.
        // Users' create form) must not see it, and must not clobber it.
        $inlineFind = $this->getJson('/api/drafts/find?'.http_build_query($this->baseParams('inline-location_id')));
        $inlineFind->assertOk();
        $this->assertNull($inlineFind->json('data'), 'the inline quick-create context must not see the standalone page draft');

        $this->postJson('/api/drafts/save', $this->baseParams('inline-location_id') + ['payload' => ['name' => 'Inline popup draft']])
            ->assertOk();

        // The standalone page's own draft must be untouched by the inline save.
        $primaryFind = $this->getJson('/api/drafts/find?'.http_build_query($this->baseParams()));
        $this->assertSame('Standalone page draft', $primaryFind->json('data.payload.name'));

        // And the inline context reads back exactly what it saved.
        $inlineFind2 = $this->getJson('/api/drafts/find?'.http_build_query($this->baseParams('inline-location_id')));
        $this->assertSame('Inline popup draft', $inlineFind2->json('data.payload.name'));
    }

    public function test_edit_drafts_are_unaffected_still_require_an_explicit_record_key(): void
    {
        $response = $this->postJson('/api/drafts/save', [
            'module' => 'Locations',
            'module_group' => 'Core',
            'form_type' => 'edit',
            'payload' => ['name' => 'x'],
        ]);

        $response->assertStatus(422);
    }
}
