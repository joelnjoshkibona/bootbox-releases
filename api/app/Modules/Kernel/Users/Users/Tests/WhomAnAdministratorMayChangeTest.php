<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Hash;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** An administrator's reach ends at their organization, at the Owner, and at an account other organizations use too. */
class WhomAnAdministratorMayChangeTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    private LocationsModel $orgA;

    private LocationsModel $orgB;

    private LocationsModel $branch;

    private UsersModel $owner;

    private UsersModel $admin;

    private UsersModel $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orgA = $this->makeOrganization('Org A');
        $this->orgB = $this->makeOrganization('Org B');
        $this->branch = $this->makeBranch($this->orgA, 'A Branch');
        $this->owner = $this->makeUserIn($this->orgA, 'owner');
        $this->admin = $this->makeUserIn($this->orgA, 'admin');
        $this->editor = $this->makeUserIn($this->orgA, 'editor', [], $this->branch);
    }

    private function req(string $method, string $url, UsersModel $as, array $body = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->asUserIn($as, $this->orgA))->json($method, $url, $body);
    }

    private function edit(UsersModel $user, UsersModel $as, array $changes)
    {
        $user->refresh();

        return $this->req('PUT', "/api/users/{$user->uuid}/edit", $as, $changes + $user->only(['name', 'username', 'email', 'phone']) + ['status_id' => (int) $user->status_id]);
    }

    private function roleOf(UsersModel $user, ?LocationsModel $at = null): ?string
    {
        $row = UserLocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $user->id)
            ->when($at, fn ($q) => $q->where('location_id', $at->id))->where('is_primary', true)->first();

        return $row ? collect(array_keys(MainRoles::roles()))->first(fn ($key) => (int) MainRoles::idFor($key) === (int) $row->role_id) : null;
    }

    public function test_a_user_of_another_organization_and_the_developer_are_out_of_reach(): void
    {
        $other = $this->makeUserIn($this->orgB, 'editor');
        foreach ([$other, UsersModel::findOrFail(UsersModel::DEVELOPER)] as $user) {
            $password = $user->password;
            $this->edit($user, $this->admin, ['password' => 'taken-over-1'])->assertNotFound();
            $this->assertSame($password, $user->fresh()->password);
            foreach (['activity-logs', 'request-logs', 'locations', 'location-roles-data', 'location-permissions-data', 'location-access-data'] as $page) {
                $status = $this->req('GET', "/api/users/{$user->uuid}/{$page}", $this->admin)->status();
                $this->assertContains($status, [403, 404], $page);
            }
            $place = ['location_id' => $this->branch->id, 'role_id' => MainRoles::idFor('viewer'), 'is_primary' => false];
            $this->req('POST', "/api/users/{$user->uuid}/manage-locations", $this->admin, ['operation' => 'assign'] + $place)->assertNotFound();
            $this->req('POST', '/api/user-locations/create', $this->admin, ['user_id' => $user->id] + $place)->assertStatus(422);
            $this->assertFalse(UserLocationsModel::withoutGlobalScopes()->where('user_id', $user->id)->where('location_id', $this->branch->id)->exists());
        }
        $row = UserLocationsModel::withoutGlobalScopes()->where('user_id', $this->editor->id)->firstOrFail();
        $this->req('PUT', "/api/user-locations/{$row->uuid}/edit", $this->admin, ['user_id' => $other->id, 'location_id' => $row->location_id, 'role_id' => $row->role_id, 'is_primary' => true])->assertStatus(422);
        $this->assertSame((int) $this->editor->id, (int) $row->fresh()->user_id);
    }

    public function test_only_an_owner_makes_or_changes_an_owner_whichever_form_is_used(): void
    {
        $owner = MainRoles::idFor('owner');
        $row = fn (UsersModel $u) => UserLocationsModel::withoutGlobalScopes()->where('user_id', $u->id)->firstOrFail();
        $byRow = fn (UsersModel $u, UsersModel $as, int $role, bool $primary = true) => $this->req('PUT', "/api/user-locations/{$row($u)->uuid}/edit", $as, ['user_id' => $u->id, 'location_id' => $row($u)->location_id, 'role_id' => $role, 'is_primary' => $primary]);

        $this->edit($this->admin, $this->admin, ['role_id' => $owner])->assertStatus(422);
        $byRow($this->admin, $this->admin, $owner)->assertStatus(422);
        $this->req('POST', "/api/users/{$this->admin->uuid}/manage-locations", $this->admin, ['operation' => 'assign', 'location_id' => $this->branch->id, 'role_id' => $owner, 'is_primary' => true])->assertStatus(422);
        $this->req('POST', '/api/users/create', $this->admin, ['name' => 'Neema', 'username' => 'neema', 'email' => 'neema@example.test', 'location_id' => $this->orgA->id, 'role_id' => $owner, 'status_id' => (int) StatusesModel::ACTIVE])->assertStatus(422);
        $byRow($this->owner, $this->admin, MainRoles::idFor('viewer'))->assertStatus(422);
        $byRow($this->owner, $this->admin, $owner, false)->assertStatus(422);
        $this->edit($this->owner, $this->owner, ['role_id' => MainRoles::idFor('viewer')])->assertStatus(422); // the last one
        $this->assertSame(['owner', 'admin'], [$this->roleOf($this->owner), $this->roleOf($this->admin)]);
        $this->assertFalse(UsersModel::where('username', 'neema')->exists());

        $this->edit($this->admin, $this->owner, ['role_id' => $owner])->assertOk();
        $this->assertSame('owner', $this->roleOf($this->admin));
    }

    public function test_an_account_above_theirs_or_shared_with_another_organization_is_not_taken_over_or_switched_off(): void
    {
        UserLocationsModel::factory()->create(['user_id' => $this->editor->id, 'location_id' => $this->orgB->id, 'role_id' => MainRoles::idFor('owner'), 'is_primary' => true]);
        foreach ([$this->owner, $this->editor] as $user) {
            foreach (['password' => 'taken-over-1', 'email' => 'mine@example.test', 'status_id' => (int) StatusesModel::INACTIVE] as $field => $value) {
                $this->edit($user, $this->admin, [$field => $value])->assertStatus(422);
            }
            $this->req('POST', '/api/users/bulk-action', $this->admin, ['action' => 'deactivate', 'mode' => 'ids', 'ids' => [$user->uuid]]);
            $this->assertSame((string) StatusesModel::ACTIVE, (string) $user->fresh()->status_id);
            $this->assertNotSame('mine@example.test', $user->fresh()->email);
        }
        // what is theirs to do still works: a name, and an account only this organization uses
        $this->edit($this->editor, $this->admin, ['name' => 'Edna Mushi'])->assertOk();
        $viewer = $this->makeUserIn($this->orgA, 'viewer');
        $this->edit($viewer, $this->admin, ['password' => 'given-by-admin-1'])->assertOk();
        $this->assertTrue(Hash::check('given-by-admin-1', $viewer->fresh()->password));
    }

    public function test_a_role_changed_in_the_user_form_counts_at_once_and_only_in_this_organization(): void
    {
        UserLocationsModel::factory()->create(['user_id' => $this->editor->id, 'location_id' => $this->orgB->id, 'role_id' => MainRoles::idFor('editor'), 'is_primary' => true]);
        $this->req('GET', '/api/users/list', $this->admin)->assertOk(); // their rights are cached
        $this->edit($this->admin, $this->owner, ['role_id' => MainRoles::idFor('viewer')])->assertOk();
        $this->edit($this->editor, $this->owner, ['role_id' => MainRoles::idFor('viewer')])->assertOk();

        $this->edit($this->editor, $this->admin, ['name' => 'Changed'])->assertForbidden();
        $this->assertSame('viewer', $this->roleOf($this->editor, $this->branch));
        $this->assertSame('editor', $this->roleOf($this->editor, $this->orgB));
    }

    public function test_a_removed_user_and_a_deleted_one_can_be_added_again_without_their_old_rights(): void
    {
        $row = UserLocationsModel::withoutGlobalScopes()->where('user_id', $this->editor->id)->firstOrFail();
        $row->update(['granted_permissions' => ['Users.delete']]);
        $this->req('POST', "/api/users/{$this->editor->uuid}/remove-from-organization", $this->admin)->assertOk();
        $invite = fn (string $email) => $this->req('POST', '/api/users/invite', $this->admin, ['contact' => $email, 'main_role' => 'viewer', 'locations' => [$this->branch->uuid]]);
        $invite($this->editor->email)->assertCreated();
        $this->assertSame('viewer', $this->roleOf($this->editor));
        $this->assertSame([], (array) UserLocationsModel::withoutGlobalScopes()->where('user_id', $this->editor->id)->sole()->granted_permissions);

        $gone = UsersModel::factory()->create(['email' => 'gone@example.test', 'password' => 'their-old-password']);
        $gone->createToken('phone');
        $gone->delete();
        $this->assertSame(0, $gone->tokens()->count(), 'a deleted user is signed out');
        $invite('gone@example.test')->assertCreated();
        $back = UsersModel::where('email', 'gone@example.test')->sole();
        $this->assertSame($gone->id, $back->id);
        $this->assertFalse(Hash::check('their-old-password', $back->password));
        $this->assertSame('viewer', $this->roleOf($back));
    }
}
