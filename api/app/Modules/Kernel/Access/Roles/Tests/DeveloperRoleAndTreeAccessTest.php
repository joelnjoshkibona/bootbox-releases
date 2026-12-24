<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Who reaches what. The Developer role is the platform account's alone; Admin holds everything an organization may
 * hold; a user at the top of the location tree reaches every record below it, and a user at a branch only theirs.
 */
class DeveloperRoleAndTreeAccessTest extends TestCase
{
    use WorksInOrganizations;

    private function as(UsersModel $user, $org): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $org);
    }

    public function test_nobody_can_be_given_the_developer_role(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');

        $this->postJson('/api/users/create', [
            'name' => 'Asha Said', 'email' => 'asha@kilima.test', 'username' => 'asha', 'phone' => '+255700000001',
            'role_id' => (int) RolesModel::DEVELOPER, 'location_id' => $org->id,
        ], $this->as($owner, $org))->assertStatus(422)->assertJsonValidationErrors('role_id');

        $this->assertSame(0, UsersModel::query()->where('email', 'asha@kilima.test')->count());
    }

    public function test_an_organization_never_sees_or_changes_the_developer_role(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');
        $developer = RolesModel::withoutGlobalScopes()->findOrFail(RolesModel::DEVELOPER);

        $this->assertNotContains('DEVELOPER', array_column($this->getJson('/api/roles/list?per_page=50', $this->as($owner, $org))->json('data.data'), 'name'));
        $this->getJson("/api/roles/{$developer->uuid}/view", $this->as($owner, $org))->assertNotFound();
        $this->putJson("/api/roles/{$developer->uuid}/edit", ['name' => 'DEVELOPER', 'description' => 'mine now'], $this->as($owner, $org))->assertNotFound();
        $this->deleteJson("/api/roles/{$developer->uuid}/delete", [], $this->as($owner, $org))->assertNotFound();
        $this->assertSame('DEVELOPER ROLE', $developer->fresh()->description);
    }

    public function test_the_developer_holds_every_permission_and_admin_every_one_but_the_platform_tools(): void
    {
        $all = PermissionsModel::query()->pluck('name')->all();
        $this->assertEqualsCanonicalizing($all, RolesModel::withoutGlobalScopes()->findOrFail(RolesModel::DEVELOPER)->permissions);

        $admin = RolesModel::withoutGlobalScopes()->findOrFail(MainRoles::idFor(RolesModel::ADMIN))->permissions;
        foreach ($all as $name) {
            MainRoles::isPlatformOnly($name)
                ? $this->assertNotContains($name, $admin, "{$name} is a platform tool, never an organization's")
                : $this->assertContains($name, $admin, "Admin holds {$name}");
        }
    }

    public function test_the_top_of_the_tree_reaches_everything_below_and_a_branch_only_its_own(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $arusha = $this->makeBranch($org, 'Arusha Branch');
        $moshi = $this->makeBranch($org, 'Moshi Branch');
        $owner = $this->makeUserIn($org, 'owner');
        $manager = $this->makeUserIn($org, 'viewer', [$this->makeCustomRole($org, 'Branch manager', ['Users.list', 'UserLocations.list'])], $arusha, ['name' => 'Neema Arusha']);
        $this->makeUserIn($org, 'viewer', [], $arusha, ['name' => 'Juma Arusha']);
        $this->makeUserIn($org, 'viewer', [], $moshi, ['name' => 'Halima Moshi']);

        $names = fn (UsersModel $user) => array_column($this->getJson('/api/users/list?per_page=100', $this->as($user, $org))->json('data.data'), 'name');
        $places = fn (UsersModel $user) => array_values(array_unique(array_column($this->getJson('/api/user-locations/list?per_page=100', $this->as($user, $org))->json('data.data'), 'location_id')));

        $this->assertContains('Halima Moshi', $names($owner));
        $this->assertContains('Juma Arusha', $names($owner));
        $this->assertEqualsCanonicalizing([$org->id, $arusha->id, $moshi->id], $places($owner));

        $this->assertContains('Juma Arusha', $names($manager));
        $this->assertNotContains('Halima Moshi', $names($manager), 'a branch does not see its sibling');
        $this->assertSame([$arusha->id], array_values($places($manager)));
    }

    public function test_a_branch_user_sees_and_changes_only_their_own_locations(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $arusha = $this->makeBranch($org, 'Arusha Branch');
        $moshi = $this->makeBranch($org, 'Moshi Branch');
        $owner = $this->makeUserIn($org, 'owner');
        $role = $this->makeCustomRole($org, 'Branch manager', ['Locations.list', 'Locations.view', 'Locations.create', 'Locations.edit', 'Locations.delete', 'UserLocations.list']);
        $manager = $this->makeUserIn($org, 'viewer', [$role], $arusha);

        $list = fn (UsersModel $user) => array_column($this->getJson('/api/locations/list?per_page=100', $this->as($user, $org))->json('data.data'), 'name');
        $this->assertEqualsCanonicalizing(['Kilima Retail', 'Arusha Branch', 'Moshi Branch'], $list($owner));
        $this->assertSame(['Arusha Branch'], $list($manager));

        $this->getJson("/api/locations/{$arusha->uuid}/view", $this->as($manager, $org))->assertOk();
        $this->getJson("/api/locations/{$moshi->uuid}/view", $this->as($manager, $org))->assertForbidden();
        $this->getJson("/api/locations/{$org->uuid}/view", $this->as($manager, $org))->assertForbidden();
        $this->putJson("/api/locations/{$moshi->uuid}/edit", ['name' => 'Mine'], $this->as($manager, $org))->assertForbidden();
        $this->deleteJson("/api/locations/{$moshi->uuid}/delete", [], $this->as($manager, $org))->assertForbidden();
        $this->getJson("/api/locations/{$moshi->uuid}/users", $this->as($manager, $org))->assertForbidden();
        $this->assertSame('Moshi Branch', $moshi->fresh()->name);

        // A new location goes under one the user reaches, never beside it.
        $new = ['name' => 'Moshi Kiosk', 'code' => 'KR-09', 'location_type_id' => $moshi->location_type_id, 'status_id' => 1];
        $this->postJson('/api/locations/create', $new + ['parent_id' => $moshi->id], $this->as($manager, $org))->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson('/api/locations/create', ['name' => 'Arusha Kiosk', 'code' => 'KR-08'] + $new + ['parent_id' => $arusha->id], $this->as($manager, $org))->assertSuccessful();

        // The top of the tree opens anything.
        $this->getJson("/api/locations/{$moshi->uuid}/view", $this->as($owner, $org))->assertOk();
    }
}
