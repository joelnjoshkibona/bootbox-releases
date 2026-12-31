<?php

namespace App\Modules\Core\Access\ViewAs\Tests;

use App\Modules\Core\Access\ViewAs\ImpersonationSessionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Mail;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** View as is read-only, audited, and bound to the admin's own token. */
class ViewAsTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $branch;

    private UsersModel $owner;

    private UsersModel $viewer;

    private UsersModel $editor;

    private RolesModel $supervisor;

    private array $ownerHeaders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->branch = $this->makeBranch($this->org, 'Arusha Branch');
        $this->supervisor = $this->makeCustomRole($this->org, 'Branch supervisor', ['Locations.list', 'Locations.view']);

        $this->owner = $this->makeUserIn($this->org, 'owner');
        $this->viewer = $this->makeUserIn($this->org, 'viewer');
        $this->editor = $this->makeUserIn($this->org, 'editor', [$this->supervisor], $this->branch);

        $this->ownerHeaders = $this->asUserIn($this->owner, $this->org);
    }

    /** One request as someone: the test process serves many requests, so forget the guard's user between them as a fresh PHP request would. */
    private function api(array $headers)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers);
    }

    private function start(array $payload, ?array $headers = null)
    {
        return $this->api($headers ?? $this->ownerHeaders)->postJson('/api/view-as/start', $payload);
    }

    private function viewerPermissions(): array
    {
        return $this->api($this->asUserIn($this->viewer, $this->org))->getJson('/api/profile')->json('data.permissions');
    }

    public function test_the_mode_migration_renames_a_stored_session_both_ways(): void
    {
        $this->start(['mode' => 'user', 'user_uuid' => $this->editor->uuid])->assertCreated();
        $migration = require base_path('app/Modules/Core/Access/ViewAs/Migrations/2026_12_14_000001_view_as_mode_user.php');

        $migration->down();
        $this->assertSame('person', ImpersonationSessionsModel::withoutGlobalScopes()->value('mode')); // glossary: allow (the old stored value)

        $migration->up();
        $this->assertSame(ImpersonationSessionsModel::MODE_USER, ImpersonationSessionsModel::withoutGlobalScopes()->value('mode'));
    }

    public function test_starting_as_a_user_opens_a_session_and_answers_with_the_banner_object(): void
    {
        $response = $this->start(['mode' => 'user', 'user_uuid' => $this->editor->uuid, 'location_uuid' => $this->branch->uuid])->assertCreated();

        $response->assertJsonPath('data.mode', 'user')
            ->assertJsonPath('data.name', $this->editor->name)
            ->assertJsonPath('data.role_label', 'Editor')
            ->assertJsonPath('data.custom_roles', ['Branch supervisor'])
            ->assertJsonPath('data.location', ['uuid' => $this->branch->uuid, 'name' => 'Arusha Branch']);
        $this->assertNotNull($response->json('data.started_at'));

        $session = ImpersonationSessionsModel::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->org->id, (int) $session->organization_id);
        $this->assertSame($this->owner->id, (int) $session->admin_user_id);
        $this->assertSame($this->editor->id, (int) $session->viewed_user_id);
        $this->assertNotNull($session->token_id);
        $this->assertNull($session->ended_at);
        $this->assertNotNull(ActivityLogsModel::query()->where('module', 'ViewAs')->where('action', 'start')->where('organization_id', $this->org->id)->first());
    }

    public function test_a_user_session_evaluates_the_request_as_the_viewed_user(): void
    {
        $this->assertContains('Users.list', $this->api($this->ownerHeaders)->getJson('/api/profile')->json('data.permissions'));
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();

        $profile = $this->api($this->ownerHeaders)->getJson('/api/profile')->assertOk();
        $this->assertEqualsCanonicalizing($this->viewerPermissions(), $profile->json('data.permissions'));
        $this->assertSame($this->viewer->id, $profile->json('data.id'));
        $this->assertSame('user', $profile->json('data.view_as.mode'));

        // The gate answers as the viewer: no Users.list, so no users list.
        $this->api($this->ownerHeaders)->getJson('/api/users/list')->assertForbidden();
        // ... and the menu is theirs.
        $users = collect($this->api($this->ownerHeaders)->getJson('/api/menus/mine')->json('data'))->firstWhere('title', 'Users and access');
        $this->assertFalse($users['visible']);
    }

    public function test_a_role_preview_is_a_synthetic_user_with_the_main_role_plus_the_custom_role(): void
    {
        $this->start(['mode' => 'role', 'main_role' => 'viewer'])->assertCreated()
            ->assertJsonPath('data.mode', 'role')->assertJsonPath('data.role_label', 'Viewer')->assertJsonPath('data.custom_roles', []);

        $profile = $this->api($this->ownerHeaders)->getJson('/api/profile')->assertOk();
        $this->assertEqualsCanonicalizing($this->viewerPermissions(), $profile->json('data.permissions'));
        $this->assertSame($this->owner->id, $profile->json('data.id')); // still the admin underneath, nobody is created
        $this->api($this->ownerHeaders)->getJson('/api/users/list')->assertForbidden();

        // Main role UNION custom role.
        $this->start(['mode' => 'role', 'main_role' => 'viewer', 'role_uuid' => $this->supervisor->uuid, 'location_uuid' => $this->branch->uuid])->assertCreated()
            ->assertJsonPath('data.custom_roles', ['Branch supervisor'])
            ->assertJsonPath('data.name', 'Branch supervisor at Arusha Branch');
        $permissions = $this->api($this->ownerHeaders)->getJson('/api/profile')->json('data.permissions');
        $this->assertEqualsCanonicalizing(array_unique(array_merge($this->viewerPermissions(), ['Locations.list', 'Locations.view'])), $permissions);
        $this->api($this->ownerHeaders)->getJson('/api/locations/list')->assertOk();

        // Never persisted: no new user, no new assignment.
        $this->assertSame(3, UsersModel::where('email', 'like', '%@%')->whereIn('id', [$this->owner->id, $this->viewer->id, $this->editor->id])->count());
    }

    public function test_a_role_preview_at_a_location_reaches_only_that_location_and_below(): void
    {
        $other = $this->makeBranch($this->org, 'Mwanza Branch');
        $child = $this->makeBranch($this->branch, 'Arusha Warehouse');

        $this->start(['mode' => 'role', 'main_role' => 'viewer', 'role_uuid' => $this->supervisor->uuid, 'location_uuid' => $this->branch->uuid])->assertCreated();

        $names = collect($this->api($this->ownerHeaders)->getJson('/api/select/Locations?per_page=100')->assertOk()->json('data.data'))->pluck('name');
        $this->assertEqualsCanonicalizing(['Arusha Branch', 'Arusha Warehouse'], $names->all());
        $this->assertNotContains($other->name, $names->all());
        $this->assertNotNull($child->id);
    }

    public function test_every_write_is_refused_while_viewing_but_reads_work(): void
    {
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();

        foreach ([
            ['postJson', '/api/menus/create', ['title' => 'x']],
            ['putJson', '/api/profile/update', ['name' => 'Hacked']],
            ['deleteJson', '/api/locations/'.$this->branch->uuid.'/delete', []],
            ['postJson', '/api/access-requests', ['permission' => 'Notifications.list']],
        ] as [$method, $url, $body]) {
            $this->api($this->ownerHeaders)->{$method}($url, $body)->assertForbidden()
                ->assertJsonPath('message', 'Read-only while viewing as someone else.');
        }

        $this->api($this->ownerHeaders)->getJson('/api/profile')->assertOk();
        $this->assertSame($this->owner->name, UsersModel::find($this->owner->id)->name);
    }

    public function test_exit_is_allowed_while_viewing_and_restores_the_admin(): void
    {
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();
        $this->api($this->ownerHeaders)->getJson('/api/users/list')->assertForbidden();

        $this->api($this->ownerHeaders)->postJson('/api/view-as/exit')->assertOk()->assertJsonPath('data.ended', true);

        $this->assertNotNull(ImpersonationSessionsModel::withoutGlobalScopes()->first()->ended_at);
        $this->api($this->ownerHeaders)->getJson('/api/users/list')->assertOk();
        $this->api($this->ownerHeaders)->putJson('/api/profile/update', ['name' => 'Back Again'])->assertOk();
        $this->api($this->ownerHeaders)->getJson('/api/view-as/current')->assertOk()->assertJsonPath('data', null);
        $this->api($this->ownerHeaders)->getJson('/api/profile')->assertJsonPath('data.view_as', null);
        $this->assertNotNull(ActivityLogsModel::query()->where('module', 'ViewAs')->where('action', 'exit')->first());
    }

    public function test_current_is_answered_as_the_real_admin_while_viewing(): void
    {
        $this->api($this->ownerHeaders)->getJson('/api/view-as/current')->assertOk()->assertJsonPath('data', null);
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();

        $this->api($this->ownerHeaders)->getJson('/api/view-as/current')->assertOk()
            ->assertJsonPath('data.mode', 'user')->assertJsonPath('data.name', $this->viewer->name)->assertJsonPath('data.role_label', 'Viewer');
    }

    public function test_logout_is_allowed_while_viewing_and_closes_the_session(): void
    {
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();

        $this->api($this->ownerHeaders)->postJson('/api/auth/logout')->assertOk();

        $this->assertNotNull(ImpersonationSessionsModel::withoutGlobalScopes()->first()->ended_at);
    }

    public function test_the_session_belongs_to_one_token_other_tokens_are_unaffected(): void
    {
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();

        // The same admin on another device / token.
        $other = $this->asUserIn($this->owner, $this->org);
        $this->api($other)->getJson('/api/users/list')->assertOk();
        $this->api($other)->putJson('/api/profile/update', ['name' => 'Still Me'])->assertOk();
        $this->api($other)->getJson('/api/view-as/current')->assertJsonPath('data', null);

        // And the first token is still read-only.
        $this->api($this->ownerHeaders)->putJson('/api/profile/update', ['name' => 'Nope'])->assertForbidden();
    }

    public function test_starting_again_closes_the_previous_session_of_the_token(): void
    {
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();
        $this->start(['mode' => 'role', 'main_role' => 'editor'])->assertCreated();

        $sessions = ImpersonationSessionsModel::withoutGlobalScopes()->orderBy('id')->get();
        $this->assertCount(2, $sessions);
        $this->assertNotNull($sessions[0]->ended_at);
        $this->assertNull($sessions[1]->ended_at);
        $this->api($this->ownerHeaders)->getJson('/api/view-as/current')->assertJsonPath('data.mode', 'role');
    }

    public function test_it_needs_users_impersonate(): void
    {
        $viewerHeaders = $this->asUserIn($this->viewer, $this->org);

        $this->start(['mode' => 'user', 'user_uuid' => $this->editor->uuid], $viewerHeaders)->assertForbidden();
        $this->api($viewerHeaders)->getJson('/api/view-as/preview?main_role=viewer')->assertForbidden();
        $this->assertSame(0, ImpersonationSessionsModel::withoutGlobalScopes()->count());

        // current and exit are open to any signed-in user so a session can always be left.
        $this->api($viewerHeaders)->getJson('/api/view-as/current')->assertOk()->assertJsonPath('data', null);
        $this->api($viewerHeaders)->postJson('/api/view-as/exit')->assertOk();
    }

    public function test_a_user_must_be_in_the_current_organization_not_yourself_not_the_developer(): void
    {
        $otherOrg = $this->makeOrganization('Pwani Agro Dealers');
        $stranger = $this->makeUserIn($otherOrg, 'owner');

        $this->start(['mode' => 'user', 'user_uuid' => $stranger->uuid])->assertStatus(422);
        $this->start(['mode' => 'user', 'user_uuid' => $this->owner->uuid])->assertStatus(422);
        $this->start(['mode' => 'user', 'user_uuid' => UsersModel::find(UsersModel::DEVELOPER)->uuid])->assertStatus(422);
        $this->start(['mode' => 'user', 'user_uuid' => '00000000-0000-4000-8000-000000000000'])->assertStatus(422);
        $this->assertSame(0, ImpersonationSessionsModel::withoutGlobalScopes()->count());
    }

    public function test_a_role_preview_validates_its_roles_and_location_inside_the_organization(): void
    {
        $otherOrg = $this->makeOrganization('Pwani Agro Dealers');
        $foreignBranch = $this->makeBranch($otherOrg, 'Bagamoyo Shop');
        $foreignRole = $this->makeCustomRole($otherOrg, 'Foreign role', []);

        $this->start(['mode' => 'role', 'main_role' => 'owner'])->assertStatus(422);
        $this->start(['mode' => 'role'])->assertStatus(422);
        $this->start(['mode' => 'role', 'main_role' => 'viewer', 'location_uuid' => $foreignBranch->uuid])->assertStatus(422);
        $this->start(['mode' => 'role', 'main_role' => 'viewer', 'role_uuid' => $foreignRole->uuid])->assertStatus(422);
        // A main role is not a custom role.
        $this->start(['mode' => 'role', 'main_role' => 'viewer', 'role_uuid' => RolesModel::where('name', 'Editor')->value('uuid')])->assertStatus(422);
        $this->assertSame(0, ImpersonationSessionsModel::withoutGlobalScopes()->count());
    }

    public function test_preview_summarizes_a_role_for_the_dialog(): void
    {
        $this->needsModule('Dashboard');
        $response = $this->api($this->ownerHeaders)
            ->getJson('/api/view-as/preview?main_role=viewer&role_uuid='.$this->supervisor->uuid.'&location_uuid='.$this->branch->uuid)->assertOk();

        $this->assertGreaterThan(0, $response->json('data.perms_count'));
        $this->assertSame('Arusha Branch and everything under it', $response->json('data.scope_label'));
        $this->assertContains('Dashboard', $response->json('data.menus'));
        $this->assertContains('Reports', $response->json('data.menus'));
        $this->assertNotContains('Users and access', $response->json('data.menus'));

        $whole = $this->api($this->ownerHeaders)->getJson('/api/view-as/preview?main_role=admin')->assertOk();
        $this->assertSame('Kilima Retail', $whole->json('data.scope_label'));
        $this->assertContains('Users and access', $whole->json('data.menus'));
    }

    public function test_sessions_are_scoped_to_their_organization(): void
    {
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();

        $this->assertSame(1, CurrentOrganization::instance()->run($this->org, fn () => ImpersonationSessionsModel::count()));
        $this->assertSame(0, CurrentOrganization::instance()->run($this->makeOrganization('Elsewhere'), fn () => ImpersonationSessionsModel::count()));
    }

    public function test_no_email_is_sent_while_viewing(): void
    {
        Mail::fake();
        $this->start(['mode' => 'user', 'user_uuid' => $this->viewer->uuid])->assertCreated();

        // The routes that would send mail are writes, and writes are refused.
        $this->api($this->ownerHeaders)->postJson('/api/users/'.$this->editor->uuid.'/resend-invitation')->assertForbidden();
        $this->api($this->ownerHeaders)->postJson('/api/auth/otp/resend', ['email' => $this->editor->email])->assertForbidden();

        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_users_lists_the_organizations_users_with_role_and_locations_for_the_dialog(): void
    {
        $this->editor->update(['name' => 'Amina Juma']);

        $rows = $this->api($this->ownerHeaders)->getJson('/api/view-as/users')->assertOk()->json('data');

        $this->assertSame(['uuid', 'name', 'initials', 'role', 'role_label', 'primary_location', 'locations'], array_keys($rows[0]));
        $amina = collect($rows)->firstWhere('uuid', $this->editor->uuid);
        $this->assertSame('AJ', $amina['initials']);
        $this->assertSame('editor', $amina['role']);
        $this->assertSame('Editor', $amina['role_label']);
        $this->assertSame(['uuid' => $this->branch->uuid, 'name' => 'Arusha Branch'], $amina['primary_location']);
        $this->assertSame([['uuid' => $this->branch->uuid, 'name' => 'Arusha Branch']], $amina['locations']);
        $this->assertContains($this->viewer->uuid, array_column($rows, 'uuid'));
    }

    public function test_users_excludes_the_caller_the_developer_system_accounts_and_other_organizations(): void
    {
        $otherOrg = $this->makeOrganization('Pwani Agro Dealers');
        $stranger = $this->makeUserIn($otherOrg, 'viewer');

        $uuids = array_column($this->api($this->ownerHeaders)->getJson('/api/view-as/users')->assertOk()->json('data'), 'uuid');

        $this->assertNotContains($this->owner->uuid, $uuids);
        $this->assertNotContains($stranger->uuid, $uuids);
        $this->assertEqualsCanonicalizing([$this->viewer->uuid, $this->editor->uuid], $uuids);
        $this->assertSame([], $this->api($this->ownerHeaders)->getJson('/api/view-as/users?search='.urlencode($stranger->name))->json('data'));
    }

    public function test_users_search_matches_name_email_and_respects_the_limit(): void
    {
        $this->viewer->update(['name' => 'Zawadi Mushi', 'email' => 'zawadi@kilima.test']);

        $byName = $this->api($this->ownerHeaders)->getJson('/api/view-as/users?search=zawa')->json('data');
        $byEmail = $this->api($this->ownerHeaders)->getJson('/api/view-as/users?search=kilima.test')->json('data');
        $limited = $this->api($this->ownerHeaders)->getJson('/api/view-as/users?limit=1')->json('data');

        $this->assertSame([$this->viewer->uuid], array_column($byName, 'uuid'));
        $this->assertSame([$this->viewer->uuid], array_column($byEmail, 'uuid'));
        $this->assertCount(1, $limited);
    }

    public function test_options_lists_custom_roles_and_locations_of_the_organization_only(): void
    {
        $otherOrg = $this->makeOrganization('Pwani Agro Dealers');
        $this->makeBranch($otherOrg, 'Tanga Branch');
        $this->makeCustomRole($otherOrg, 'Other supervisor', ['Locations.list']);

        $data = $this->api($this->ownerHeaders)->getJson('/api/view-as/options')->assertOk()->json('data');

        $this->assertSame([['uuid' => $this->supervisor->uuid, 'name' => 'Branch supervisor']], $data['custom_roles']);
        $this->assertSame([
            ['uuid' => $this->org->uuid, 'name' => 'Kilima Retail', 'depth' => 0],
            ['uuid' => $this->branch->uuid, 'name' => 'Arusha Branch', 'depth' => 1],
        ], $data['locations']);
    }

    public function test_users_and_options_need_users_impersonate(): void
    {
        $viewerHeaders = $this->asUserIn($this->viewer, $this->org);

        $this->api($viewerHeaders)->getJson('/api/view-as/users')->assertForbidden();
        $this->api($viewerHeaders)->getJson('/api/view-as/options')->assertForbidden();
    }

    public function test_profile_reports_whether_the_user_has_an_active_push_device(): void
    {
        $this->assertFalse($this->api($this->ownerHeaders)->getJson('/api/profile')->json('data.has_push_device'));

        UserDeviceTokensModel::create(['user_id' => $this->owner->id, 'token' => 'abc', 'platform' => 'web', 'is_active' => false, 'created_by_id' => $this->owner->id]);
        $this->assertFalse($this->api($this->ownerHeaders)->getJson('/api/profile')->json('data.has_push_device'));

        UserDeviceTokensModel::create(['user_id' => $this->owner->id, 'token' => 'def', 'platform' => 'web', 'is_active' => true, 'created_by_id' => $this->owner->id]);
        $this->assertTrue($this->api($this->ownerHeaders)->getJson('/api/profile')->json('data.has_push_device'));
    }
}
