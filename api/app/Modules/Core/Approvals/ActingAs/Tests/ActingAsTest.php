<?php

namespace App\Modules\Core\Approvals\ActingAs\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\Users\Users\UsersFlags;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/**
 * Acting as. Off by default. On, an accepted delegation opened to act, covering every request type and inside
 * its dates, gives the delegate the delegator's permissions and locations on top of their own: never the sensitive ones,
 * never chained, decided per request; what they do on those rights alone is recorded as on the delegator's behalf.
 */
class ActingAsTest extends TestCase
{
    use WorksWithApprovals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpApprovals();
    }

    protected function tearDown(): void
    {
        $this->tearDownApprovals();
        parent::tearDown();
    }

    private function delegate(UsersModel $from, UsersModel $to, array $overrides = []): ApprovalDelegationsModel
    {
        return ApprovalDelegationsModel::query()->create($overrides + [
            'delegator_user_id' => $from->id, 'delegate_user_id' => $to->id, 'valid_from' => now()->toDateString(), 'valid_to' => now()->addDays(2)->toDateString(),
            'status' => ApprovalDelegationsModel::STATUS_ACCEPTED, 'acting_as' => true, 'created_by_id' => $from->id, 'organization_id' => $this->org->id,
        ]);
    }

    private function names(UsersModel $user): array
    {
        $this->app->forgetScopedInstances(); // a new request

        return EffectivePermissionService::instance()->forRequest($user, null, (int) $this->org->id);
    }

    public function test_it_is_off_by_default(): void
    {
        $this->delegate($this->omari, $this->rehema);
        $this->assertNotContains('Users.list', $this->names($this->rehema));
        $this->getJson('/api/users/list', $this->as($this->rehema))->assertForbidden();
        $this->assertSame([], $this->getJson('/api/profile', $this->as($this->rehema))->json('data.acting_as'));
    }

    public function test_on_it_adds_the_delegators_rights_but_never_the_sensitive_ones(): void
    {
        $this->needsModule('Reports'); // its rights are the example
        config(['acting_as.enabled' => true]);
        $this->delegate($this->omari, $this->rehema);
        $names = $this->names($this->rehema);

        $this->assertContains('Users.list', $names);
        $this->assertContains('Locations.edit', $names);
        $this->assertContains('Reports.list', $names); // still their own
        foreach (['Users.impersonate', 'Roles.edit', 'Permissions.edit', 'ApprovalDelegations.create', 'ApiKeys.create', 'Settings.edit', 'Logs.list'] as $never) {
            $this->assertNotContains($never, $names, "{$never} passed on");
        }
        $this->getJson('/api/users/list', $this->as($this->rehema))->assertOk();
        $this->getJson('/api/roles/list', $this->as($this->rehema))->assertForbidden();

        $profile = $this->getJson('/api/profile', $this->as($this->rehema))->json('data.acting_as');
        $this->assertSame([['uuid' => $this->omari->uuid, 'name' => 'Omari Mwinyi', 'until' => now()->addDays(2)->toDateString(), 'reason' => null]], $profile);
    }

    public function test_only_while_every_condition_holds(): void
    {
        config(['acting_as.enabled' => true]);
        $d = $this->delegate($this->omari, $this->rehema, ['status' => ApprovalDelegationsModel::STATUS_REQUESTED]);
        $this->assertNotContains('Users.list', $this->names($this->rehema), 'asked, not accepted');

        $d->update(['status' => ApprovalDelegationsModel::STATUS_ACCEPTED, 'acting_as' => false]);
        $this->assertNotContains('Users.list', $this->names($this->rehema), 'not opened to act');

        $d->update(['acting_as' => true, 'valid_from' => now()->addDay()->toDateString()]);
        $this->assertNotContains('Users.list', $this->names($this->rehema), 'not started');

        $d->update(['valid_from' => now()->toDateString()]);
        $d->requestTypes()->sync([$this->type('Jobs.reopen')->id]);
        $this->assertNotContains('Users.list', $this->names($this->rehema), 'covers only some request types');

        $d->requestTypes()->sync([]);
        $this->assertContains('Users.list', $this->names($this->rehema));
        $d->update(['status' => ApprovalDelegationsModel::STATUS_ENDED]);
        $this->assertNotContains('Users.list', $this->names($this->rehema), 'ended');
    }

    public function test_it_does_not_chain(): void
    {
        config(['acting_as.enabled' => true]);
        $hamisi = $this->makeMember($this->org, 'editor', [], $this->branch, ['name' => 'Hamisi Swai']);
        $this->delegate($this->amina, $hamisi); // the owner's cover
        $this->delegate($hamisi, $this->rehema); // the cover's cover

        $this->assertContains('Locations.create', $this->names($hamisi));
        $rehema = $this->names($this->rehema);
        $this->assertContains('Users.list', $rehema); // Hamisi's own (an editor)
        $this->assertNotContains('Locations.create', $rehema); // only Amina's: not passed on twice
    }

    public function test_locations_are_reached_and_what_is_done_on_borrowed_rights_is_recorded_as_on_their_behalf(): void
    {
        config(['acting_as.enabled' => true]);
        $branch = $this->makeBranch($this->org, 'Second branch');
        $before = app(LocationContextService::class)->getUserAccessibleLocations($this->rehema);
        $this->assertNotContains((int) $branch->id, $before);

        $this->delegate($this->omari, $this->rehema);
        $this->app->forgetScopedInstances();
        $this->assertContains((int) $branch->id, app(LocationContextService::class)->getUserAccessibleLocations($this->rehema));

        $own = $this->branch->fresh();
        $this->putJson("/api/locations/{$own->uuid}/edit", ['name' => 'Arusha by the market', 'code' => $own->code, 'location_type_id' => $own->location_type_id,
            'parent_id' => $own->parent_id, 'status_id' => $own->status_id], $this->as($this->rehema))->assertOk();
        $log = ActivityLogsModel::query()->where('module', 'LocationsModel')->where('action', 'update')->latest('id')->firstOrFail();
        $this->assertSame((int) $this->rehema->id, (int) $log->user_id);
        $this->assertSame((int) $this->omari->id, (int) $log->on_behalf_of_user_id);

        $rows = $this->getJson("/api/locations/{$this->branch->uuid}/activity", $this->as($this->amina))->assertOk()->json('data');
        $history = collect($rows)->firstWhere('id', $log->id);
        $this->assertSame('Omari Mwinyi', $history['on_behalf_of']['name']);
        $this->assertStringEndsWith('(acting as Omari Mwinyi)', $history['action_label']);
    }

    public function test_a_product_flags_a_user_in_the_users_list_and_a_failing_flagger_never_breaks_it(): void
    {
        UsersFlags::register(fn (array $ids) => in_array((int) $this->omari->id, $ids, true) ? [(int) $this->omari->id => 'On leave until 5 Dec'] : []);
        UsersFlags::register(fn () => throw new \RuntimeException('a product bug'));
        try {
            $rows = collect($this->getJson('/api/users/list', $this->as($this->amina))->assertOk()->json('data.data'))->keyBy('uuid');
            $this->assertSame(['text' => 'On leave until 5 Dec'], $rows[$this->omari->uuid]['flag']);
            $this->assertNull($rows[$this->rehema->uuid]['flag']);
        } finally {
            UsersFlags::forget();
        }
    }
}
