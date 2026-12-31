<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\Contracts\NoInvitations;
use App\Modules\Kernel\Users\Users\Mail\UserInvitationMail;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Users screen: list columns and filters, invite by email or phone, the main role. */
class UsersScreenTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    private LocationsModel $orgA;

    private LocationsModel $orgB;

    private LocationsModel $branchA;

    private LocationsModel $branchB;

    private UsersModel $owner;

    private UsersModel $admin;

    private UsersModel $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = $this->makeOrganization('Org A');
        $this->orgB = $this->makeOrganization('Org B');
        $this->branchA = $this->makeBranch($this->orgA, 'A Branch');
        $this->branchB = $this->makeBranch($this->orgB, 'B Branch');
        $this->owner = $this->makeUserIn($this->orgA, 'owner', [], null, ['name' => 'Olive Owner']);
        $this->admin = $this->makeUserIn($this->orgA, 'admin', [], null, ['name' => 'Adam Admin']);
        $this->editor = $this->makeUserIn($this->orgA, 'editor', [], $this->branchA, ['name' => 'Edna Editor']);
    }

    private function req(string $method, string $url, ?UsersModel $as = null, array $body = [], ?LocationsModel $org = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->asUserIn($as ?? $this->owner, $org ?? $this->orgA))->json($method, $url, $body);
    }

    public function test_list_rows_carry_the_organization_columns(): void
    {
        $this->editor->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_secret' => 'SECRET', 'last_logged_in_at' => now()])->save();
        UserLocationsModel::withoutGlobalScopes()->where('user_id', $this->editor->id)->update(['granted_permissions' => json_encode(['Reports.list', 'Logs.list'])]);

        $rows = collect($this->req('GET', '/api/users/list?params[per_page]=100')->assertOk()->json('data.data'))->keyBy('uuid');
        $row = $rows[$this->editor->uuid];

        $this->assertSame(['key' => 'editor', 'label' => 'Editor'], $row['main_role']);
        $this->assertSame(['uuid' => $this->branchA->uuid, 'name' => 'A Branch'], $row['primary_location']);
        $this->assertSame('on', $row['two_factor']);
        $this->assertSame(2, $row['direct_count']);
        $this->assertNotNull($row['last_active_at']);
        $this->assertArrayHasKey('sign_in_ids', $row);
        $this->assertSame('off', $rows[$this->admin->uuid]['two_factor']);
        $this->assertSame(0, $rows[$this->admin->uuid]['direct_count']);
    }

    public function test_filter_fields_and_filters_by_role_location_and_two_step(): void
    {
        $keys = collect($this->req('GET', '/api/users/list')->json('data.filterFields'))->pluck('key')->all();
        $this->assertSame(['search', 'main_role', 'status_id', 'primary_location', 'two_factor', 'last_logged_in_at'], $keys);

        $uuids = fn (string $query) => collect($this->req('GET', '/api/users/list?params[per_page]=100&'.$query)->assertOk()->json('data.data'))->pluck('uuid')->all();

        $this->assertSame([$this->admin->uuid], $uuids('filters[main_role][operator]=in&filters[main_role][value][]=admin'));
        $this->assertSame([$this->editor->uuid], $uuids('filters[primary_location][operator]=in&filters[primary_location][value][]='.$this->branchA->id));
        $this->assertEqualsCanonicalizing([$this->owner->uuid, $this->admin->uuid, $this->editor->uuid], $uuids('filters[primary_location][operator]=in&filters[primary_location][value][]='.$this->orgA->id.'&filters[primary_location][below]=1'));
        $this->assertCount(3, $uuids('filters[two_factor][operator]=in&filters[two_factor][value][]=off'));
        $this->assertSame([], $uuids('filters[two_factor][operator]=in&filters[two_factor][value][]=on'));
    }

    public function test_sorting_by_main_role_puts_the_owner_first(): void
    {
        $order = collect($this->req('GET', '/api/users/list?params[sort]=main_role&params[order]=asc')->assertOk()->json('data.data'))->pluck('uuid')->all();
        $this->assertSame([$this->owner->uuid, $this->admin->uuid, $this->editor->uuid], $order);
    }

    public function test_invite_by_email_creates_a_pending_user_and_the_invitation(): void
    {
        $this->needsModule('UserInvitations');
        $response = $this->req('POST', '/api/users/invite', null, [
            'contact' => 'New.User@Example.com', 'main_role' => 'editor', 'locations' => [$this->branchA->uuid, $this->orgA->uuid],
        ])->assertCreated()->assertJsonPath('data.delivery', 'email');

        $user = UsersModel::where('email', 'new.user@example.com')->firstOrFail();
        $this->assertSame('new.user', $user->name);
        $this->assertSame(StatusesModel::PENDING, (string) $user->status_id);
        $response->assertJsonPath('data.user.uuid', $user->uuid)->assertJsonPath('data.user.main_role.key', 'editor')->assertJsonPath('data.user.primary_location.name', 'A Branch');
        $this->assertNull($response->json('data.invite_link'));

        $rows = UserLocationsModel::withoutGlobalScopes()->where('user_id', $user->id)->orderByDesc('is_primary')->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows[0]->is_primary);
        $this->assertSame($this->branchA->id, $rows[0]->location_id);
        $this->assertSame(MainRoles::idFor('editor'), $rows[0]->role_id);
        $this->assertSame([], $rows[1]->roles);
        $this->assertDatabaseHas('user_invitations', ['user_id' => $user->id]);
    }

    public function test_the_invitation_email_names_the_organization_and_keeps_the_token_out_of_notifications(): void
    {
        $this->needsModule('UserInvitations');
        Mail::fake();
        $this->req('POST', '/api/users/invite', $this->owner, ['contact' => 'mail.me@example.com', 'main_role' => 'viewer', 'locations' => [$this->orgA->uuid]])->assertCreated();

        $user = UsersModel::where('email', 'mail.me@example.com')->firstOrFail();
        // the invitation remembers its organization; the email goes straight to the address.
        $this->assertDatabaseHas('user_invitations', ['user_id' => $user->id, 'organization_id' => $this->orgA->id]);
        Mail::assertQueued(UserInvitationMail::class, fn (UserInvitationMail $mail) => $mail->hasTo('mail.me@example.com')
            && $mail->organizationName === $this->orgA->name
            && $mail->inviterName === $this->owner->name
            && str_contains($mail->link, '/accept-invitation?token='));
        $this->assertSame(0, DB::table('notifications')->where('recipient_user_id', $user->id)->count());
    }

    public function test_with_invitations_switched_off_add_user_makes_an_active_user_and_sends_nothing(): void
    {
        $this->app->bind(Invitations::class, NoInvitations::class); // what the platform has without the feature
        $this->req('POST', '/api/users/invite', null, [
            'contact' => 'zawadi@example.com', 'main_role' => 'editor', 'locations' => [$this->branchA->uuid],
        ])->assertCreated()->assertJsonPath('data.delivery', 'none');

        $user = UsersModel::where('email', 'zawadi@example.com')->firstOrFail();
        $this->assertSame(StatusesModel::ACTIVE, (string) $user->status_id, 'active at once: they set a password with Forgot password');
        $this->assertDatabaseMissing('user_invitations', ['user_id' => $user->id]);

        // and there is no invitation to resend
        $this->req('POST', "/api/users/{$user->uuid}/resend-invitation")->assertStatus(422);
        $this->assertSame(StatusesModel::ACTIVE, (string) $user->fresh()->status_id);
    }

    public function test_invite_accepts_location_ids_as_the_api_select_sends_them(): void
    {
        $this->req('POST', '/api/users/invite', null, ['contact' => 'ids@example.com', 'main_role' => 'viewer', 'locations' => [$this->branchA->id, $this->orgA->id]])
            ->assertCreated()->assertJsonPath('data.user.primary_location.uuid', $this->branchA->uuid);
    }

    public function test_invite_by_phone_without_an_sms_sender_returns_the_link(): void
    {
        $this->needsModule('UserInvitations');
        $this->req('POST', '/api/users/invite', null, ['contact' => '0700 046 102', 'main_role' => 'viewer', 'locations' => [$this->orgA->uuid]])
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'link')
            ->assertJsonPath('data.user.phone', '+255700046102')
            ->assertJsonStructure(['data' => ['invite_link']]);
    }

    public function test_an_existing_user_from_another_organization_is_added_not_duplicated(): void
    {
        $other = $this->makeUserIn($this->orgB, 'editor', [], null, ['email' => 'shared@example.com']);
        $before = UsersModel::count();

        $this->req('POST', '/api/users/invite', null, ['contact' => 'shared@example.com', 'main_role' => 'viewer', 'locations' => [$this->orgA->uuid]])
            ->assertCreated()->assertJsonPath('data.user.uuid', $other->uuid);

        $this->assertSame($before, UsersModel::count());
        // Their role in the other organization is untouched.
        $this->req('GET', '/api/users/list?params[per_page]=100', $other, [], $this->orgB)->assertOk()->assertJsonPath('data.data.0.main_role.key', 'editor');
    }

    public function test_inviting_someone_already_in_the_organization_is_refused(): void
    {
        $this->req('POST', '/api/users/invite', null, ['contact' => (string) $this->editor->email, 'main_role' => 'viewer', 'locations' => [$this->orgA->uuid]])
            ->assertStatus(422)->assertJsonValidationErrors('contact');
    }

    public function test_an_address_held_by_a_platform_account_is_refused_and_the_account_is_untouched(): void
    {
        // DEVELOPER_EMAIL may be a real user's address; inviting that user must not hand the developer account
        // to the organization.
        UsersModel::whereKey(UsersModel::DEVELOPER)->update(['email' => 'user@example.com']);
        $before = UsersModel::count();

        $this->req('POST', '/api/users/invite', null, ['contact' => 'User@Example.com', 'main_role' => 'viewer', 'locations' => [$this->orgA->uuid]])
            ->assertStatus(422)->assertJsonValidationErrors('contact');

        $this->assertSame($before, UsersModel::count());
        $this->assertFalse(UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->where('location_id', $this->orgA->id)->exists());
    }

    public function test_only_an_owner_can_invite_an_owner(): void
    {
        $body = ['contact' => 'boss@example.com', 'main_role' => 'owner', 'locations' => [$this->orgA->uuid]];
        $this->req('POST', '/api/users/invite', $this->admin, $body)->assertForbidden();
        $this->req('POST', '/api/users/invite', $this->owner, $body)->assertCreated();
    }

    public function test_a_location_of_another_organization_is_refused(): void
    {
        $this->req('POST', '/api/users/invite', null, ['contact' => 'x@example.com', 'main_role' => 'viewer', 'locations' => [$this->branchB->uuid]])
            ->assertStatus(422)->assertJsonValidationErrors('locations');
        $this->assertNull(UsersModel::where('email', 'x@example.com')->first());
    }

    public function test_invite_and_main_role_need_their_permissions(): void
    {
        $this->req('POST', '/api/users/invite', $this->editor, ['contact' => 'y@example.com', 'main_role' => 'viewer', 'locations' => [$this->orgA->uuid]])->assertForbidden();
        $this->req('PUT', "/api/users/{$this->admin->uuid}/main-role", $this->editor, ['main_role' => 'viewer'])->assertForbidden();
    }

    public function test_changing_the_main_role_updates_the_primary_row(): void
    {
        $this->req('PUT', "/api/users/{$this->editor->uuid}/main-role", $this->admin, ['main_role' => 'viewer'])
            ->assertOk()->assertJsonPath('data.main_role.key', 'viewer');

        $this->assertSame(MainRoles::idFor('viewer'), UserLocationsModel::withoutGlobalScopes()->where('user_id', $this->editor->id)->value('role_id'));
    }

    public function test_owner_roles_are_protected(): void
    {
        // An admin cannot touch an owner, nor make an owner.
        $this->req('PUT', "/api/users/{$this->owner->uuid}/main-role", $this->admin, ['main_role' => 'viewer'])->assertForbidden();
        $this->req('PUT', "/api/users/{$this->editor->uuid}/main-role", $this->admin, ['main_role' => 'owner'])->assertForbidden();

        // The last owner cannot be demoted, even by themselves.
        $this->req('PUT', "/api/users/{$this->owner->uuid}/main-role", $this->owner, ['main_role' => 'admin'])->assertStatus(422);

        // With a second owner the first can step down.
        $this->req('PUT', "/api/users/{$this->admin->uuid}/main-role", $this->owner, ['main_role' => 'owner'])->assertOk();
        $this->req('PUT', "/api/users/{$this->owner->uuid}/main-role", $this->owner, ['main_role' => 'admin'])->assertOk();
    }

    public function test_main_role_cannot_reach_a_user_of_another_organization(): void
    {
        $other = $this->makeUserIn($this->orgB, 'editor');
        $this->req('PUT', "/api/users/{$other->uuid}/main-role", null, ['main_role' => 'viewer'])->assertNotFound();
        $this->assertSame(MainRoles::idFor('editor'), UserLocationsModel::withoutGlobalScopes()->where('user_id', $other->id)->value('role_id'));
    }

    public function test_removing_a_user_ends_their_access_here_and_nowhere_else(): void
    {
        UserLocationsModel::factory()->create(['user_id' => $this->editor->id, 'location_id' => $this->orgA->id, 'role_id' => MainRoles::idFor('viewer'), 'is_primary' => false]);
        UserLocationsModel::factory()->create(['user_id' => $this->editor->id, 'location_id' => $this->orgB->id, 'role_id' => MainRoles::idFor('viewer'), 'is_primary' => true]);
        $remove = fn (UsersModel $user, UsersModel $as) => $this->req('POST', "/api/users/{$user->uuid}/remove-from-organization", $as);

        // one who may not manage users, an Admin on an Owner, and the only Owner on themselves are refused
        $remove($this->admin, $this->editor)->assertForbidden();
        $remove($this->owner, $this->owner)->assertStatus(422);
        $this->makeUserIn($this->orgA, 'owner', [], null, ['name' => 'Second Owner']);
        $remove($this->owner, $this->admin)->assertStatus(422)->assertJsonPath('message', 'Only an Owner can remove another Owner.');

        $remove($this->editor, $this->admin)->assertOk();
        $this->req('GET', '/api/users/list', $this->editor)->assertForbidden();
        $left = UserLocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $this->editor->id)->pluck('location_id')->all();
        $this->assertSame([$this->orgB->id], $left, 'their place in another organization stays');
        $this->assertNotNull(UsersModel::withoutGlobalScopes()->whereNull('deleted_at')->find($this->editor->id), 'and so does their account');
        $remove($this->editor, $this->admin)->assertNotFound();
    }
}
