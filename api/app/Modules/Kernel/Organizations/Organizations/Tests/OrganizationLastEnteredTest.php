<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The last entered organization, per user, and the developer is in every organization, with no permissions in it). */
class OrganizationLastEnteredTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $orgA;

    private LocationsModel $orgB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = $this->makeOrganization('Alpha Traders');
        $this->orgB = $this->makeOrganization('Beta Traders');
    }

    private function primaryRow(UsersModel $user, LocationsModel $organization): UserLocationsModel
    {
        return Organizations::assignments($user, $organization->id)->where('is_primary', true)->sole();
    }

    public function test_enter_stamps_the_primary_row_in_that_organization_only(): void
    {
        $user = $this->makeUserIn($this->orgA, 'owner');
        $this->makeUserRow($user, $this->orgB);
        Sanctum::actingAs($user);

        $this->assertNull($this->primaryRow($user, $this->orgA)->last_entered_at);

        Carbon::setTestNow('2026-10-13 09:30:00');
        $response = $this->postJson('/api/organizations/enter', ['slug' => $this->orgA->slug])->assertOk();
        $this->assertTrue(Carbon::parse($response->json('data.last_used_at'))->equalTo(Carbon::parse('2026-10-13 09:30:00')));

        $this->assertNotNull($this->primaryRow($user, $this->orgA)->last_entered_at);
        $this->assertNull($this->primaryRow($user, $this->orgB)->last_entered_at);

        Carbon::setTestNow();
    }

    public function test_mine_returns_last_used_at_per_organization(): void
    {
        $user = $this->makeUserIn($this->orgA, 'owner');
        $this->makeUserRow($user, $this->orgB);
        Sanctum::actingAs($user);

        $before = collect($this->getJson('/api/organizations/mine')->assertOk()->json('data'))->pluck('last_used_at', 'slug');
        $this->assertNull($before[$this->orgA->slug]);
        $this->assertNull($before[$this->orgB->slug]);

        Carbon::setTestNow('2026-10-13 09:30:00');
        $this->postJson('/api/organizations/enter', ['slug' => $this->orgB->slug])->assertOk();

        $after = collect($this->getJson('/api/organizations/mine')->assertOk()->json('data'))->pluck('last_used_at', 'slug');
        $this->assertTrue(Carbon::parse($after[$this->orgB->slug])->equalTo(Carbon::parse('2026-10-13 09:30:00')));
        $this->assertNull($after[$this->orgA->slug]);

        Carbon::setTestNow();
    }

    public function test_a_developer_without_a_row_enters_without_a_stamp(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $this->postJson('/api/organizations/enter', ['slug' => $this->orgA->slug])->assertOk()
            ->assertJsonPath('data.last_used_at', null);
        $this->assertSame(0, Organizations::assignments(UsersModel::find(UsersModel::DEVELOPER), $this->orgA->id)->count());
    }

    public function test_the_developer_enters_a_new_organization_and_holds_every_permission_there(): void
    {
        $creator = UsersModel::factory()->create();
        Sanctum::actingAs($creator);
        $this->postJson('/api/organizations/create', ['name' => 'Fresh Fields', 'slug' => 'fresh-fields'])->assertCreated();

        $this->app['auth']->forgetGuards();
        $developer = UsersModel::find(UsersModel::DEVELOPER);
        Sanctum::actingAs($developer);

        $this->postJson('/api/organizations/enter', ['slug' => 'fresh-fields'])->assertOk();
        $mine = collect($this->getJson('/api/organizations/mine')->assertOk()->json('data'))->firstWhere('slug', 'fresh-fields');
        $this->assertSame('developer', $mine['role'], 'the chooser names the developer, never a blank role');
        $this->withHeader('X-Organization', 'fresh-fields')->getJson('/api/menus/mine')->assertOk();
        // Replacing the earlier rule that asked only whether they were in it: unassigned, the developer still holds every permission there.
        $this->withHeader('X-Organization', 'fresh-fields')->getJson('/api/locations/list')->assertOk();
        $this->withHeader('X-Organization', 'fresh-fields')->getJson('/api/users/list')->assertOk();
        $this->assertSame(0, Organizations::assignments($developer, Organizations::query()->where('slug', 'fresh-fields')->value('id'))->count());
    }

    private function makeUserRow(UsersModel $user, LocationsModel $organization): void
    {
        $row = $this->primaryRow($user, $this->orgA);
        UserLocationsModel::create([
            'user_id' => $user->id, 'location_id' => $organization->id, 'role_id' => $row->role_id,
            'is_primary' => true, 'roles' => [], 'created_by_id' => UsersModel::SYSTEM,
        ]);
    }
}
