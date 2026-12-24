<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\AccentTokens;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The org picker's endpoints: they need a signed-in user but no X-Organization header. */
class OrganizationsEndpointsTest extends TestCase
{
    private LocationsModel $orgA;

    private LocationsModel $orgB;

    private UsersModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organizations::find($this->organizationId());
        $this->orgA->update(['name' => 'Kilima Retail']);
        $this->orgB = LocationsModel::factory()->root()->create(['name' => 'Aardvark Traders']);
        $this->member = UsersModel::factory()->create();

        $this->assign($this->member, $this->orgA, 'Owner');
        $this->assign($this->member, $this->orgB, 'Viewer');
        CurrentOrganization::instance()->run($this->orgA, fn () => OrganizationSettings::putBranding('teal'));
    }

    private function role(string $name): RolesModel
    {
        // Main roles are shared system rows, so they are made outside any organization.
        return CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->firstOrCreate(
            ['name' => $name, 'organization_id' => null],
            ['role_type' => 'system', 'status_id' => StatusesModel::ACTIVE, 'permissions' => [], 'created_by_id' => UsersModel::SYSTEM]
        ));
    }

    private function assign(UsersModel $user, LocationsModel $organization, string $role): void
    {
        UserLocationsModel::create([
            'user_id' => $user->id, 'location_id' => $organization->id, 'role_id' => $this->role($role)->id,
            'is_primary' => true, 'roles' => [], 'created_by_id' => UsersModel::SYSTEM,
        ]);
    }

    public function test_mine_lists_the_users_organizations_by_name_with_role_and_accent(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->getJson('/api/organizations/mine')->assertOk();

        $this->assertSame(['Aardvark Traders', 'Kilima Retail'], array_column($response->json('data'), 'name'));
        $this->assertSame([
            'uuid' => $this->orgA->uuid, 'name' => 'Kilima Retail', 'slug' => $this->orgA->slug, 'initial' => 'K',
            'accent' => 'teal', 'accent_tokens' => AccentTokens::derive('teal'), 'role' => 'owner', 'role_name' => 'Owner', 'last_used_at' => null, 'opens_at_start' => false, 'app_lock_minutes' => 0,
        ], $response->json('data.1'));
        $this->assertSame('viewer', $response->json('data.0.role'));
        $this->assertNull($response->json('data.0.accent'));
        $this->assertNull($response->json('data.0.accent_tokens'));
    }

    public function test_mine_leaves_out_organizations_the_user_is_not_in(): void
    {
        $outsider = UsersModel::factory()->create();
        $this->assign($outsider, $this->orgB, 'Editor');
        Sanctum::actingAs($outsider);

        $this->assertSame([$this->orgB->slug], array_column($this->getJson('/api/organizations/mine')->assertOk()->json('data'), 'slug'));
    }

    public function test_the_developer_sees_every_organization(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $slugs = array_column($this->getJson('/api/organizations/mine')->assertOk()->json('data'), 'slug');

        $this->assertContains($this->orgA->slug, $slugs);
        $this->assertContains($this->orgB->slug, $slugs);
    }

    public function test_mine_works_with_a_stale_or_missing_organization_header(): void
    {
        $leaver = UsersModel::factory()->create();
        $this->assign($leaver, $this->orgB, 'Viewer');
        Sanctum::actingAs($leaver);

        $this->withHeader('X-Organization', $this->orgA->slug)->getJson('/api/organizations/mine')->assertOk();
        $this->getJson('/api/organizations/mine')->assertOk();
    }

    public function test_it_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/organizations/mine')->assertUnauthorized();
        $this->postJson('/api/organizations/enter', ['slug' => $this->orgA->slug])->assertUnauthorized();
        $this->postJson('/api/organizations/create', [])->assertUnauthorized();
    }

    public function test_enter_remembers_the_organization_and_the_open_last_choice(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/organizations/enter', ['slug' => $this->orgB->slug])
            ->assertOk()->assertJsonPath('data.slug', $this->orgB->slug)->assertJsonPath('data.role', 'viewer');
        $user = $this->member->fresh();
        $this->assertSame($this->orgB->id, $user->last_organization_id);
        $this->assertFalse($user->open_last_organization);

        $this->postJson('/api/organizations/enter', ['slug' => $this->orgA->slug, 'open_last' => true])->assertOk();
        $user = $this->member->fresh();
        $this->assertSame($this->orgA->id, $user->last_organization_id);
        $this->assertTrue($user->open_last_organization);

        // Entering without the flag keeps the choice.
        $this->postJson('/api/organizations/enter', ['slug' => $this->orgB->slug])->assertOk();
        $this->assertTrue($this->member->fresh()->open_last_organization);

        $this->postJson('/api/organizations/enter', ['slug' => $this->orgB->slug, 'open_last' => false])->assertOk();
        $this->assertFalse($this->member->fresh()->open_last_organization);
    }

    public function test_mine_marks_the_organization_home_opens(): void
    {
        Sanctum::actingAs($this->member);
        $opens = fn () => array_column($this->getJson('/api/organizations/mine')->assertOk()->json('data'), 'opens_at_start', 'slug');

        // nothing chosen yet, so "/" shows the chooser.
        $this->assertSame([], array_keys(array_filter($opens())));

        $this->postJson('/api/organizations/enter', ['slug' => $this->orgA->slug, 'open_last' => true])->assertOk();
        $this->assertSame([$this->orgA->slug], array_keys(array_filter($opens())));

        // The switcher sends no choice: the last organization moves and the choice stays.
        $this->postJson('/api/organizations/enter', ['slug' => $this->orgB->slug, 'open_last' => null])->assertOk();
        $this->assertSame([$this->orgB->slug], array_keys(array_filter($opens())));

        $this->postJson('/api/organizations/enter', ['slug' => $this->orgB->slug, 'open_last' => false])->assertOk();
        $this->assertSame([], array_keys(array_filter($opens())));
    }

    public function test_enter_refuses_non_members_and_unknown_slugs(): void
    {
        $outsider = UsersModel::factory()->create();
        $this->assign($outsider, $this->orgB, 'Viewer');
        Sanctum::actingAs($outsider);

        $this->postJson('/api/organizations/enter', ['slug' => $this->orgA->slug])->assertForbidden();
        $this->postJson('/api/organizations/enter', ['slug' => 'nowhere'])->assertNotFound();
        $this->postJson('/api/organizations/enter', [])->assertStatus(422);
        $this->assertNull($outsider->fresh()->last_organization_id);
    }

    public function test_slug_available(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/organizations/slug-available?slug=fresh-name')->assertOk()->assertJsonPath('data.available', true);
        $this->getJson('/api/organizations/slug-available?slug='.$this->orgA->slug)->assertOk()->assertJsonPath('data.available', false);

        foreach (['login', 'orgs', 'design', 'api', 'f', 'admin'] as $reserved) {
            $this->getJson("/api/organizations/slug-available?slug={$reserved}")->assertOk()->assertJsonPath('data.available', false);
        }
    }

    public function test_create_makes_the_root_location_owner_assignment_and_default_settings_in_one_go(): void
    {
        $creator = UsersModel::factory()->create();
        Sanctum::actingAs($creator);

        $response = $this->postJson('/api/organizations/create', ['name' => 'Mwanga Seeds', 'slug' => 'mwanga-seeds', 'accent' => 'violet'])
            ->assertCreated();

        $this->assertSame([
            'name' => 'Mwanga Seeds', 'slug' => 'mwanga-seeds', 'initial' => 'M', 'accent' => 'violet', 'accent_tokens' => AccentTokens::derive('violet'),
            'role' => 'owner', 'role_name' => 'Owner', 'last_used_at' => null, 'opens_at_start' => false, 'app_lock_minutes' => 0,
        ], collect($response->json('data'))->except('uuid')->all());

        $organization = Organizations::findBySlug('mwanga-seeds');
        $this->assertSame($organization->uuid, $response->json('data.uuid'));
        $this->assertNull($organization->parent_id);
        $this->assertSame($organization->id, $organization->organization_id);
        $this->assertSame('ORG', LocationsTypeCode::of($organization));
        $this->assertSame($creator->id, (int) $organization->created_by_id);

        $assignment = UserLocationsModel::query()->where('user_id', $creator->id)->sole();
        $this->assertSame($organization->id, $assignment->location_id);
        $this->assertTrue($assignment->is_primary);
        $this->assertSame('owner', RolesModel::keyFor(RolesModel::withoutGlobalScopes()->find($assignment->role_id)->name));
        $this->assertTrue(Organizations::isMember($creator, $organization->id));

        CurrentOrganization::instance()->run($organization, function () {
            $this->assertFalse(SettingsModel::getSetting('require_2fa')); // the Owner switches it on when ready
            $this->assertEquals(['accent' => 'violet', 'accent_tokens' => AccentTokens::derive('violet')], SettingsModel::getSetting('branding'));
        });
        // Other organizations keep the app-wide defaults.
        CurrentOrganization::instance()->run($this->orgB, fn () => $this->assertFalse(SettingsModel::getSetting('require_2fa')));

        // The new member can list it and work in it.
        $this->getJson('/api/organizations/mine')->assertOk()->assertJsonPath('data.0.slug', 'mwanga-seeds');
    }

    public function test_create_validates_name_and_slug(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Sanctum::actingAs(UsersModel::factory()->create());
        $this->postJson('/api/organizations/create', ['name' => 'Fine', 'slug' => 'fine'])->assertCreated();

        foreach ([
            ['name' => 'X', 'slug' => 'ok-slug'],
            ['name' => str_repeat('n', 121), 'slug' => 'ok-slug'],
            ['name' => 'Fine', 'slug' => 'a'],
            ['name' => 'Fine', 'slug' => str_repeat('a', 61)],
            ['name' => 'Fine', 'slug' => 'Upper-Case'],
            ['name' => 'Fine', 'slug' => 'has space'],
            ['name' => 'Fine', 'slug' => 'under_score'],
            ['name' => 'Fine', 'slug' => '-leading'],
            ['name' => 'Fine', 'slug' => 'fine'],
            ['name' => 'Fine', 'slug' => $this->orgA->slug],
            ['name' => 'Fine', 'slug' => 'admin'],
            ['name' => 'Fine', 'slug' => 'login'],
            ['name' => 'Fine', 'slug' => 'ok-slug', 'accent' => str_repeat('a', 21)],
            ['slug' => 'ok-slug'],
            ['name' => 'Fine'],
        ] as $payload) {
            $this->postJson('/api/organizations/create', $payload)->assertStatus(422);
        }

        $this->assertNull(Organizations::findBySlug('ok-slug'));
    }

    public function test_create_is_all_or_nothing(): void
    {
        $this->role('Owner');
        Sanctum::actingAs(UsersModel::factory()->create());
        // Break the settings step: with no app-wide branding row the whole creation must roll back.
        SettingsModel::withoutGlobalScopes()->where('key', 'branding')->delete();

        $this->assertGreaterThanOrEqual(400, $this->postJson('/api/organizations/create', ['name' => 'Half Made', 'slug' => 'half-made'])->status());

        $this->assertNull(Organizations::findBySlug('half-made'));
    }

    public function test_creating_is_limited_to_five_an_hour(): void
    {
        Sanctum::actingAs(UsersModel::factory()->create());

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/organizations/create', ['name' => "Org {$i}", 'slug' => "org-{$i}"])->assertCreated();
        }

        $this->postJson('/api/organizations/create', ['name' => 'Org 6', 'slug' => 'org-6'])->assertStatus(429);
    }

    public function test_locations_create_can_never_make_a_root(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $payload = [
            'name' => 'Sneaky Root', 'code' => 'SNEAK',
            'location_type_id' => LocationTypesModel::query()->value('id'),
            'status_id' => StatusesModel::ACTIVE,
        ];

        $this->postJson('/api/locations/create', $payload)->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson('/api/locations/create', $payload + ['parent_id' => null])->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->assertNull(Organizations::query()->where('name', 'Sneaky Root')->first());
    }
}

/** Reads a location's type code for the assertions above. */
final class LocationsTypeCode
{
    public static function of(LocationsModel $location): ?string
    {
        return LocationTypesModel::withoutGlobalScopes()->whereKey($location->location_type_id)->value('code');
    }
}
