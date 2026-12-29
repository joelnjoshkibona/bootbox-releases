<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsController;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ModuleSaves;
use App\Platform\Actions\SaveChanges;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Services\BaseService;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Creating and changing a record can wait for approval: nothing is saved before it, the request shows what would be, the
 * record is then the requester's, and a newer change is never overwritten. No way in gets round it, and no request ever
 * keeps a secret.
 */
class SavesCanWaitTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $branch;

    private UsersModel $amina;

    private UsersModel $omari;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->branch = $this->makeBranch($this->org, 'Arusha Branch');
        $this->amina = $this->makeUserIn($this->org, 'owner', userAttributes: ['name' => 'Amina Juma']);
        $this->omari = $this->makeUserIn($this->org, 'admin', userAttributes: ['name' => 'Omari Mwinyi']);
    }

    private function as(UsersModel $user): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $this->org);
    }

    private function switchOn(string ...$codes): void
    {
        foreach ($codes as $code) {
            $this->postJson("/api/request-types/actions/{$code}/active", ['active' => true], $this->as($this->amina))->assertOk();
        }
    }

    private function approve(string $request): array
    {
        return $this->postJson("/api/requests/{$request}/act", ['decision' => 'approve'], $this->as($this->amina))->assertOk()->json('data');
    }

    private function body(array $change = []): array
    {
        $b = $this->branch->fresh();

        return $change + ['name' => $b->name, 'code' => $b->code, 'location_type_id' => $b->location_type_id, 'parent_id' => $b->parent_id, 'status_id' => $b->status_id];
    }

    private function edit(array $change, ?string $note = null, ?UsersModel $by = null)
    {
        return $this->putJson("/api/locations/{$this->branch->uuid}/edit", $this->body($change) + ($note === null ? [] : ['_approval' => ['note' => $note]]), $this->as($by ?? $this->omari));
    }

    public function test_a_change_waits_shows_what_changes_and_is_saved_as_the_one_who_asked(): void
    {
        $this->switchOn('Locations.edit');
        $store = $this->makeBranch($this->org, 'Moshi Branch');

        $change = ['name' => 'Arusha Store', 'parent_id' => $store->id];
        $rows = [['label' => 'Name', 'was' => 'Arusha Branch', 'now' => 'Arusha Store'], ['label' => 'Parent', 'was' => 'Kilima Retail', 'now' => 'Moshi Branch']];
        $held = $this->edit($change)->assertStatus(409)->json('data');
        $this->assertSame([true, 'Locations.edit', $this->branch->uuid, null, $rows], [$held['approval'], $held['action'], $held['subject_id'], $held['open'], $held['changes']]);
        $this->assertSame(0, RequestsModel::withoutGlobalScopes()->count(), 'looking is not asking');

        $request = $this->edit($change, 'New sign is up')->assertStatus(202)->json('data.approval_request.uuid');
        $this->assertSame('Arusha Branch', $this->branch->fresh()->name);
        $this->getJson("/api/requests/{$request}/view", $this->as($this->amina))->assertOk()->assertJsonPath('data.changes', $rows)->assertJsonPath('data.creates', false)->assertJsonPath('data.note', 'New sign is up');

        // one open change per record; what the rules refuse cannot be asked for
        $this->assertNotNull($this->edit(['name' => 'Another'], 'again')->assertStatus(409)->json('data.open.number'));
        $this->edit(['name' => ''], 'empty')->assertStatus(422);
        $this->assertSame(1, RequestsModel::withoutGlobalScopes()->count());

        $this->assertNull($this->approve($request)['not_run_reason']);
        $now = $this->branch->fresh();
        $this->assertSame(['Arusha Store', $store->id, $this->omari->id], [$now->name, $now->parent_id, $now->updated_by_id]);
    }

    public function test_a_newer_change_is_never_overwritten(): void
    {
        $this->switchOn('Locations.edit');
        $request = $this->edit(['name' => 'Arusha Store'], 'x')->assertStatus(202)->json('data.approval_request.uuid');
        $this->edit(['name' => 'Arusha Main'], null, $this->amina)->assertOk(); // the Owner's own runs at once

        $why = $this->approve($request)['not_run_reason'];
        $this->assertStringContainsString('Amina Juma changed', $why);
        $this->assertSame('Arusha Main', $this->branch->fresh()->name);
    }

    public function test_text_that_looks_like_the_same_number_is_a_change_and_only_an_edit_that_changes_nothing_passes(): void
    {
        $this->branch->update(['phone' => '0700059983', 'code' => '007', 'opening_hours' => '1e3', 'address' => 'Sokoine Road', 'latitude' => -3.5, 'longitude' => 36.5]);
        $this->switchOn('Locations.edit');

        foreach (['phone' => '712000001', 'code' => '7', 'opening_hours' => '1000', 'address' => 'Sokoine  Road'] as $field => $value) {
            $this->edit([$field => $value])->assertStatus(409)->assertJsonPath('data.changes.0.now', $value);
        }
        $this->assertSame(['0700059983', '007', '1e3', 'Sokoine Road'], array_values($this->branch->fresh()->only(['phone', 'code', 'opening_hours', 'address'])));

        // the same values, a number however it is written, are no change: nothing to ask for
        $this->edit(['phone' => '0700059983', 'latitude' => '-3.50', 'longitude' => 36.5])->assertOk();
    }

    public function test_lines_that_cannot_be_compared_are_shown_beside_the_other_changes(): void
    {
        $lines = [['uuid' => 'x', 'item' => 'Sugar', 'quantity' => 40, 'unit_price' => 2500], ['item' => 'Rice', 'quantity' => 5, 'unit_price' => 3000]];
        $named = new class extends LocationsModel
        {
            public const LINES = ['model' => LocationsModel::class, 'key' => 'parent_id'];
        };
        foreach ([$this->branch, $named->newFromBuilder($this->branch->getRawOriginal())] as $record) {
            $changes = SaveChanges::present(SaveChanges::of('Locations', $record, ['name' => 'Arusha Store', 'lines' => $lines]));
            $this->assertSame(['Name', 'Lines'], array_column($changes, 'label'), 'the approver sees the lines, not only the name');
            $this->assertSame('Item Sugar, Quantity 40, Unit price 2500, Item Rice, Quantity 5, Unit price 3000', $changes[1]['now']);
        }
    }

    public function test_new_records_wait_side_by_side_and_link_to_what_they_became(): void
    {
        $this->switchOn('Locations.create');
        $new = fn (string $name, string $code) => $this->postJson('/api/locations/create', ['name' => $name, 'code' => $code, 'location_type_id' => $this->branch->location_type_id, 'parent_id' => $this->org->id, 'status_id' => StatusesModel::ACTIVE, '_approval' => ['note' => '']], $this->as($this->omari));
        $first = $new('Dodoma Branch', 'DOD')->assertStatus(202)->json('data.approval_request.uuid');
        $second = $new('Dodoma Branch', 'DOD')->assertStatus(202)->json('data.approval_request.uuid');
        $this->assertSame(0, LocationsModel::withoutGlobalScopes()->where('code', 'DOD')->count());

        $done = $this->approve($first);
        $made = LocationsModel::withoutGlobalScopes()->where('code', 'DOD')->sole();
        $this->assertSame([null, "locations/{$made->uuid}", true], [$done['not_run_reason'], $done['subject']['path'], $done['creates']]);
        $this->assertSame($this->omari->id, $made->created_by_id);

        // the rules are asked again: the code is taken now
        $this->assertNotNull($this->approve($second)['not_run_reason']);
        $this->assertSame(1, LocationsModel::withoutGlobalScopes()->where('code', 'DOD')->count());
    }

    public function test_an_approved_save_needs_the_requester_to_still_have_the_right(): void
    {
        $this->switchOn('Locations.edit');
        $request = $this->edit(['name' => 'Arusha Store'], 'x')->assertStatus(202)->json('data.approval_request.uuid');
        $this->omari->update(['status_id' => StatusesModel::INACTIVE]);

        $this->assertStringContainsString('not active', $this->approve($request)['not_run_reason']);
        $this->assertSame('Arusha Branch', $this->branch->fresh()->name);
    }

    public function test_every_way_to_change_or_copy_a_role_waits(): void
    {
        $role = RolesModel::withoutGlobalScopes()->where('uuid', $this->postJson('/api/roles/create', ['name' => 'Cashier', 'permissions' => ['Locations.list']], $this->as($this->amina))->assertCreated()->json('data.uuid'))->sole();
        $this->switchOn('Roles.edit', 'Roles.create');
        $more = ['permissions' => ['Locations.list', 'Locations.view']];

        $this->putJson("/api/roles/{$role->uuid}/edit", ['name' => 'Till'], $this->as($this->omari))->assertStatus(409)->assertJsonPath('data.action', 'Roles.edit');
        $this->postJson("/api/roles/{$role->uuid}/manage-permissions", $more, $this->as($this->omari))->assertStatus(409);
        $this->putJson("/api/roles/{$role->uuid}/permissions", $more, $this->as($this->omari))->assertStatus(409);
        $this->postJson("/api/roles/{$role->uuid}/duplicate", [], $this->as($this->omari))->assertStatus(409)->assertJsonPath('data.action', 'Roles.create');
        $this->assertSame([$role->permissions, 1], [$role->fresh()->permissions, RolesModel::withoutGlobalScopes()->where('role_type', 'custom')->count()]);

        $ask = ['_approval' => ['note' => '']];
        $change = $this->putJson("/api/roles/{$role->uuid}/permissions", $more + $ask, $this->as($this->omari))->assertStatus(202)->json('data.approval_request.uuid');
        $copy = $this->postJson("/api/roles/{$role->uuid}/duplicate", $ask, $this->as($this->omari))->assertStatus(202)->json('data.approval_request.uuid');
        $this->assertNull($this->approve($change)['not_run_reason']);
        $this->assertContains('Locations.view', $role->fresh()->permissions);
        $this->assertNull($this->approve($copy)['not_run_reason']);
        $this->assertSame(2, RolesModel::withoutGlobalScopes()->where('role_type', 'custom')->count());
    }

    public function test_an_api_key_does_not_get_round_it(): void
    {
        $this->needsModule('ApiKeys');
        $this->switchOn('Locations.edit');
        Route::middleware(['api', 'auth:sanctum', 'apikey', 'permission:Locations.edit'])->put('api/key-probe/locations/{uuid}', [LocationsController::class, 'editLocations']);
        $secret = $this->postJson('/api/api-keys', ['name' => 'Sync', 'scopes' => ['Locations.edit']], $this->as($this->omari))->assertCreated()->json('data.secret');

        $this->app['auth']->forgetGuards();
        $this->putJson("/api/key-probe/locations/{$this->branch->uuid}", $this->body(['name' => 'Arusha Store']), ['Authorization' => "Bearer {$secret}", 'Accept' => 'application/json'])->assertStatus(409);
        $this->assertSame('Arusha Branch', $this->branch->fresh()->name);
    }

    public function test_what_takes_a_password_can_never_wait_and_the_rest_says_why_not(): void
    {
        foreach (array_keys(ModuleSaves::KEYS) as $key) {
            $this->assertNotContains('Users', ModuleSaves::modules($key));
            $this->assertNotContains('Settings', ModuleSaves::modules($key));
            foreach (ModuleSaves::routed($key) as $module) {
                $entry = ModuleRegistry::enabled()[$module];
                if (str_starts_with($entry['namespace'], 'App\\Modules\\Core\\Approvals\\')) {
                    continue; // asking for an approval is not itself asked for
                }
                if (! in_array($module, ModuleSaves::modules($key), true)) {
                    $this->assertNotEmpty($entry['manifest'][$key]['approval_why'] ?? null, "{$module}.{$key} is ruled out without saying why.");

                    continue;
                }
                // a service that skips the gate would be a way round it
                $service = new ReflectionClass("{$entry['namespace']}\\Services\\{$module}".ModuleSaves::KEYS[$key]);
                $this->assertTrue(
                    ($service->isSubclassOf(BaseService::class) && $service->getMethod('execute')->class === BaseService::class) || str_contains((string) file_get_contents($service->getFileName()), 'ActionGate::holdsSave($this'),
                    "{$service->getName()} must extend BaseService, call ActionGate::holdsSave() once its values are checked, or be ruled out in module.json.",
                );
            }
        }
    }
}
