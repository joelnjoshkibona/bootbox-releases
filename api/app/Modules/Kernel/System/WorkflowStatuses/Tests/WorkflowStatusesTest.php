<?php

namespace App\Modules\Kernel\System\WorkflowStatuses\Tests;

use App\Modules\Kernel\System\WorkflowStatuses\WorkflowRegistry;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Workflow statuses through the API: each organization gets the declared statuses, admins relabel them, codes never change. */
class WorkflowStatusesTest extends TestCase
{
    use WorksInOrganizations;

    private const DEFAULTS = [
        ['code' => 'open', 'label' => 'Open', 'labels' => ['sw' => 'Wazi'], 'tone' => 'info', 'sort_order' => 1, 'is_terminal' => false],
        // an older declaration's Swahili, still read
        ['code' => 'done', 'label' => 'Done', 'label_sw' => 'Imekamilika', 'tone' => 'ok', 'sort_order' => 2, 'is_terminal' => true],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('probe_statuses', fn ($t) => WorkflowRegistry::columns($t));
        WorkflowRegistry::register('probe', 'probe_statuses', self::DEFAULTS);
    }

    protected function tearDown(): void
    {
        WorkflowRegistry::forget('probe');
        Schema::dropIfExists('probe_statuses');
        parent::tearDown();
    }

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asUserIn($user, $org);
    }

    public function test_settings_lists_the_workflows_with_their_names(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $list = collect($this->getJson('/api/workflow-statuses/workflows', $this->as($this->makeUserIn($org, 'viewer'), $org))->assertOk()->json('data'))->keyBy('key');
        $this->assertSame(['key' => 'probe', 'name' => 'Probe', 'names' => [], 'module' => 'Test'], $list['probe']); // no name declared: the key in words
    }

    public function test_every_organization_reads_its_own_copy_of_the_declared_statuses_in_order(): void
    {
        $kilima = $this->makeOrganization('Kilima Retail');
        $rows = $this->getJson('/api/workflow-statuses?workflow=probe', $this->as($this->makeUserIn($kilima, 'viewer'), $kilima))->assertOk()->json('data');
        $this->assertSame(['open', 'done'], array_column($rows, 'code'));
        $this->assertSame(['id', 'code', 'label', 'labels', 'tone', 'sort_order', 'is_terminal', 'label_sw', 'locked'], array_keys($rows[0]));
        $this->assertSame([['sw' => 'Wazi'], ['sw' => 'Imekamilika']], array_column($rows, 'labels'));
        $this->assertSame(['Wazi', 'Imekamilika'], array_column($rows, 'label_sw'), 'phone apps installed before labels read label_sw');
        $this->assertTrue($rows[1]['is_terminal']);
        $this->assertSame([false, true], array_column($rows, 'locked')); // a terminal status is locked by default

        $pwani = $this->makeOrganization('Pwani Agro');
        $theirs = $this->getJson('/api/workflow-statuses?workflow=probe', $this->as($this->makeUserIn($pwani, 'viewer'), $pwani))->assertOk()->json('data');
        $this->assertSame(['open', 'done'], array_column($theirs, 'code'));
        $this->assertNotSame($rows[0]['id'], $theirs[0]['id']);
        $this->assertDatabaseCount('probe_statuses', 4);
    }

    public function test_an_admin_relabels_retones_and_reorders_but_never_changes_a_code_and_reset_restores(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->as($this->makeUserIn($org, 'owner'), $org);
        $open = $this->getJson('/api/workflow-statuses?workflow=probe', $owner)->json('data.0.id');

        $rows = $this->patchJson("/api/workflow-statuses/probe/{$open}", ['label' => 'To do', 'tone' => 'wait', 'sort_order' => 3], $owner)->assertOk()->json('data');
        $this->assertSame(['done', 'open'], array_column($rows, 'code'));
        $this->assertSame('To do', $rows[1]['label']);

        $this->patchJson("/api/workflow-statuses/probe/{$open}", ['code' => 'todo'], $owner)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->patchJson("/api/workflow-statuses/probe/{$open}", ['tone' => 'purple'], $owner)->assertStatus(422)->assertJsonValidationErrors('tone');
        $this->patchJson('/api/workflow-statuses/probe/999999', ['label' => 'X'], $owner)->assertNotFound();

        // each language's words; a language the product lacks is refused; '' clears one
        $rows = $this->patchJson("/api/workflow-statuses/probe/{$open}", ['labels' => ['sw' => 'Kufanya']], $owner)->assertOk()->json('data');
        $this->assertSame(['sw' => 'Kufanya'], $rows[1]['labels']);
        $this->patchJson("/api/workflow-statuses/probe/{$open}", ['labels' => ['xx' => 'Nope']], $owner)->assertStatus(422)->assertJsonValidationErrors('labels');
        $rows = $this->patchJson("/api/workflow-statuses/probe/{$open}", ['label_sw' => 'Kazi mpya'], $owner)->assertOk()->json('data');
        $this->assertSame('Kazi mpya', $rows[1]['label_sw'], 'an installed phone app still sets the Swahili');
        $rows = $this->patchJson("/api/workflow-statuses/probe/{$open}", ['labels' => ['sw' => '']], $owner)->assertOk()->json('data');
        $this->assertSame([], $rows[1]['labels']);

        $rows = $this->postJson('/api/workflow-statuses/probe/reset', [], $owner)->assertOk()->json('data');
        $this->assertSame(['open', 'done'], array_column($rows, 'code'));
        $this->assertSame(['Open', 'info', ['sw' => 'Wazi']], [$rows[0]['label'], $rows[0]['tone'], $rows[0]['labels']]);
    }

    public function test_a_status_reads_in_the_language_asked_and_in_english_otherwise(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $this->getJson('/api/workflow-statuses?workflow=probe', $this->as($this->makeUserIn($org, 'viewer'), $org))->assertOk();
        $open = app(WorkflowStatuses::class)->rows('probe')->firstWhere('code', 'open');
        $this->assertSame('Wazi', $open->labelIn('sw'));
        $this->assertSame('Open', $open->labelIn('en'));
        $this->assertSame('Open', $open->labelIn('fr'));
        $this->assertSame(['Open', 'Wazi'], $open->allLabels());
    }

    public function test_the_migration_moves_each_tables_swahili_into_labels(): void
    {
        Schema::create('old_statuses', function ($t) {
            $t->id();
            $t->unsignedBigInteger('organization_id')->nullable();
            $t->string('code', 60);
            $t->string('label', 120);
            $t->string('label_sw', 120)->nullable();
        });
        \DB::table('old_statuses')->insert([['code' => 'open', 'label' => 'Open', 'label_sw' => 'Wazi'], ['code' => 'done', 'label' => 'Done', 'label_sw' => null]]);
        $migration = require base_path('app/Modules/Kernel/System/WorkflowStatuses/Migrations/2026_12_14_000001_status_labels_in_every_language.php');
        $migration->probeTables = ['old_statuses'];
        try {
            $migration->up();
            $this->assertFalse(Schema::hasColumn('old_statuses', 'label_sw'));
            // read as JSON: MySQL hands a JSON column back in its own spacing
            $this->assertSame([['sw' => 'Wazi'], null], \DB::table('old_statuses')->orderBy('id')->pluck('labels')->map(fn ($l) => $l === null ? null : json_decode($l, true))->all());
            $migration->down();
            $this->assertSame(['Wazi', null], \DB::table('old_statuses')->orderBy('id')->pluck('label_sw')->all());
        } finally {
            Schema::dropIfExists('old_statuses');
        }
    }

    public function test_a_viewer_cannot_relabel_and_another_organization_cannot_reach_a_row(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $viewer = $this->as($this->makeUserIn($org, 'viewer'), $org);
        $open = $this->getJson('/api/workflow-statuses?workflow=probe', $viewer)->json('data.0.id');
        $this->patchJson("/api/workflow-statuses/probe/{$open}", ['label' => 'Nope'], $viewer)->assertForbidden();

        $other = $this->makeOrganization('Pwani Agro');
        $this->patchJson("/api/workflow-statuses/probe/{$open}", ['label' => 'Nope'], $this->as($this->makeUserIn($other, 'owner'), $other))->assertNotFound();
    }

    public function test_filling_in_skips_a_code_another_request_just_inserted(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'viewer'), $org);
        // Another request got there first with one of the codes
        \DB::table('probe_statuses')->insert(['organization_id' => $org->id, 'code' => 'done', 'label' => 'Done', 'tone' => 'ok', 'sort_order' => 2, 'is_terminal' => true, 'created_at' => now(), 'updated_at' => now()]);

        $rows = $this->getJson('/api/workflow-statuses?workflow=probe', $as)->assertOk()->json('data');
        $this->assertSame(['open', 'done'], array_column($rows, 'code'));
        $this->assertDatabaseCount('probe_statuses', 2);
    }

    public function test_an_unknown_workflow_is_refused(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $this->getJson('/api/workflow-statuses?workflow=nope', $this->as($this->makeUserIn($org, 'viewer'), $org))->assertStatus(422);
    }
}
