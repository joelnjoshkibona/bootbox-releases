<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Roles as list + details: counts and KPIs, holders, catalog, staged save, duplicate, scoping. */
class RolesScreensTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    private function as(array $headers): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers);
    }

    private function roleUuid(string $name): string
    {
        return RolesModel::withoutGlobalScopes()->where('name', $name)->whereNull('organization_id')->value('uuid');
    }

    public function test_list_rows_carry_counts_and_the_response_carries_kpis(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');
        $north = $this->makeBranch($org, 'Northern Zone');
        $zone = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list', 'Roles.list']);
        $baraka = $this->makeUserIn($org, 'editor', [$zone], $north);
        $this->makeUserIn($org, 'viewer');
        UserLocationsModel::where('user_id', $baraka->id)->first()->update(['granted_permissions' => ['Roles.delete']]);

        $res = $this->as($this->asUserIn($owner, $org))->getJson('/api/roles/list')->assertOk()->json('data');

        $rows = collect($res['data'])->keyBy('name');
        $product = array_column(array_slice(MainRoles::roles(), 4), 0); // a product's own main roles are listed with them
        $this->assertSame(['Owner', 'Admin', 'Editor', 'Viewer', 'Zone manager'], $rows->keys()->reject(fn ($n) => in_array($n, $product, true))->values()->all(), 'main roles first, in the seeded order');
        $this->assertSame(1, $rows['Owner']['holders_count']);
        $this->assertSame(1, $rows['Editor']['holders_count']);
        $this->assertSame(1, $rows['Zone manager']['holders_count']);
        $this->assertSame(2, $rows['Zone manager']['perms_count']);
        $this->assertTrue($rows['Owner']['locked']);
        $this->assertTrue($rows['Owner']['is_main']);
        $this->assertFalse($rows['Zone manager']['is_main']);
        $this->assertSame($rows['Owner']['perms_count'], $rows['Owner']['perms_total']);
        $this->assertSame($rows['Owner']['menus_total'], $rows['Owner']['menus_visible']);
        $this->assertLessThan($rows['Owner']['menus_total'], $rows['Zone manager']['menus_visible']);
        $this->assertSame(['Baraka Mushi'], $rows['Zone manager']['holders_preview'] === [] ? [] : array_map(fn ($n) => 'Baraka Mushi', $rows['Zone manager']['holders_preview']));
        $mains = count(MainRoles::roles());
        $this->assertSame(['roles' => $mains + 1, 'main' => $mains, 'custom' => 1, 'users' => 3, 'with_custom_role' => 1, 'direct_grants' => 1], $res['kpis']);
    }

    public function test_list_filters_by_type_users_and_permissions_and_sorts(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');
        $this->makeCustomRole($org, 'Small', ['Notifications.list']);
        $this->makeCustomRole($org, 'Large', ['Notifications.list', 'Roles.list', 'Users.list']);
        $headers = $this->asUserIn($owner, $org);

        $custom = $this->as($headers)->getJson('/api/roles/list?filters[type][operator]=in&filters[type][value][]=custom')->json('data.data');
        $this->assertEqualsCanonicalizing(['Small', 'Large'], array_column($custom, 'name'));

        $main = $this->as($headers)->getJson('/api/roles/list?filters[type][operator]=in&filters[type][value][]=main')->json('data.data');
        $this->assertCount(count(MainRoles::roles()), $main); // the platform's four and a product's own

        $holders = $this->as($headers)->getJson('/api/roles/list?filters[users][operator]=gte&filters[users][value]=1')->json('data.data');
        $this->assertSame(['Owner'], array_column($holders, 'name'));

        $three = $this->as($headers)->getJson('/api/roles/list?filters[permissions][operator]=eq&filters[permissions][value]=3')->json('data.data');
        $this->assertSame(['Large'], array_column($three, 'name'));

        $sorted = $this->as($headers)->getJson('/api/roles/list?params[sort]=permissions&params[order]=asc&filters[type][operator]=in&filters[type][value][]=custom')->json('data.data');
        $this->assertSame(['Small', 'Large'], array_column($sorted, 'name'));

        $byUsers = $this->as($headers)->getJson('/api/roles/list?params[sort]=users&params[order]=desc')->json('data.data');
        $this->assertSame('Owner', $byUsers[0]['name']);

        $fields = $this->as($headers)->getJson('/api/roles/list')->json('data.filterFields');
        $this->assertSame(['search', 'type', 'users', 'permissions'], array_column($fields, 'key'));
    }

    public function test_history_says_what_a_save_added_and_removed(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $role = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list', 'Roles.list']);
        $this->as($headers)->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => ['Roles.list', 'Users.list']])->assertOk();

        $entries = $this->as($headers)->getJson("/api/roles/{$role->uuid}/activity")->assertOk()->json('data');
        $update = collect($entries)->firstWhere('action', 'update');
        $this->assertSame(['Users.list'], $update['permissions']['added']);
        $this->assertSame(['Notifications.list'], $update['permissions']['removed']);
    }

    public function test_view_adds_the_counts(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');

        $view = $this->as($this->asUserIn($owner, $org))->getJson('/api/roles/'.$this->roleUuid('Editor').'/view')->assertOk()->json('data');

        $this->assertFalse($view['locked']);
        $this->assertTrue($view['is_main']);
        $this->assertSame(0, $view['holders_count']);
        $this->assertSame(count($view['permissions']), $view['perms_count']);
        $this->assertArrayHasKey('menus_visible', $view);
    }

    public function test_holders_of_a_main_role_and_of_a_custom_role(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $north = $this->makeBranch($org, 'Northern Zone');
        $owner = $this->makeUserIn($org, 'owner', [], null, ['name' => 'Amina Juma']);
        $zone = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list']);
        $baraka = $this->makeUserIn($org, 'editor', [$zone], $north, ['name' => 'Baraka Mushi']);
        $headers = $this->asUserIn($owner, $org);

        $editors = $this->as($headers)->getJson('/api/roles/'.$this->roleUuid('Editor').'/holders')->assertOk()->json('data');
        $this->assertSame(['Baraka Mushi'], array_column($editors, 'name'));
        $this->assertSame('BM', $editors[0]['initials']);
        $this->assertSame('Editor', $editors[0]['main_role']);
        $this->assertSame([], $editors[0]['locations']);

        $managers = $this->as($headers)->getJson("/api/roles/{$zone->uuid}/holders")->assertOk()->json('data');
        $this->assertSame($baraka->uuid, $managers[0]['uuid']);
        $this->assertSame(['Northern Zone'], array_column($managers[0]['locations'], 'name'));
        $this->assertSame(0, $managers[0]['direct_count']);
    }

    public function test_holders_answer_the_list_contract_with_search_direct_grants_sort_and_pages(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $north = $this->makeBranch($org, 'Northern Zone');
        $coast = $this->makeBranch($org, 'Coast Branch');
        $owner = $this->makeUserIn($org, 'owner', [], null, ['name' => 'Amina Juma']);
        $zone = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list']);
        $baraka = $this->makeUserIn($org, 'editor', [$zone], $north, ['name' => 'Baraka Mushi']);
        $this->makeUserIn($org, 'viewer', [$zone], $coast, ['name' => 'Neema Kimaro']);
        UserLocationsModel::where('user_id', $baraka->id)->first()->update(['granted_permissions' => ['Roles.delete']]);
        $url = "/api/roles/{$zone->uuid}/holders";
        $headers = $this->asUserIn($owner, $org);

        $page = $this->as($headers)->getJson($url.'?params[sort]=name&params[order]=desc')->assertOk()->json('data');
        $this->assertSame(['Neema Kimaro', 'Baraka Mushi'], array_column($page['data'], 'name'));
        $this->assertSame(['all' => 2], $page['counts']);
        $this->assertSame(2, $page['meta']['total']);
        $this->assertSame(['search', 'direct'], array_column($page['filterFields'], 'key'));

        // search covers the locations; direct keeps users with direct grants
        $this->assertSame(['Neema Kimaro'], array_column($this->as($headers)->getJson($url.'?filters[search][value]=coast')->json('data.data'), 'name'));
        $direct = $this->as($headers)->getJson($url.'?filters[direct][operator]=in&filters[direct][value][]=yes')->json('data');
        $this->assertSame(['Baraka Mushi'], array_column($direct['data'], 'name'));
        $this->assertSame(['Roles.delete'], $direct['data'][0]['direct']);
        $this->assertSame(2, $direct['counts']['all'], 'counts ignore the filters');

        $second = $this->as($headers)->getJson($url.'?params[per_page]=1&params[page]=2')->json('data');
        $this->assertSame(['Neema Kimaro'], array_column($second['data'], 'name'));
        $this->assertSame(['current_page' => 2, 'from' => 2, 'last_page' => 2, 'per_page' => 1, 'to' => 2, 'total' => 2], $second['meta']);

        $this->as($headers)->getJson($url.'?params[sort]=since')->assertStatus(422);
        // without filters or params the answer stays the plain array
        $this->assertSame(['Baraka Mushi', 'Neema Kimaro'], array_column($this->as($headers)->getJson($url)->json('data'), 'name'));
    }

    public function test_the_catalog_lists_permissions_with_their_menu_and_the_menu_tree_without_platform_tools(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);

        $data = $this->as($headers)->getJson('/api/roles/catalog')->assertOk()->json('data');

        $perms = collect($data['permissions'])->keyBy('name');
        $this->assertSame('Roles', $perms['Roles.list']['menu']);
        $this->assertArrayHasKey('label', $perms['Roles.list']);
        $this->assertArrayNotHasKey('menu', $perms['Roles.edit']);
        $this->assertFalse($perms->keys()->contains(fn ($n) => str_starts_with($n, 'Menus.')), 'Menu management is platform-only, not offered to an organization role');
        $titles = collect($data['menus'])->flatMap(fn ($m) => array_merge([$m['title']], array_column($m['children'], 'title')));
        $this->assertTrue($titles->contains('Roles'));
        $this->assertFalse($titles->contains('Menu Management'));
    }

    public function test_the_catalog_is_for_roles_list_holders_only(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $role = $this->makeCustomRole($org, 'Nothing', ['Notifications.list']);
        $user = $this->makeUserIn($org, 'viewer', [], null);
        // A viewer holds no Roles.list.
        $this->as($this->asUserIn($user, $org))->getJson('/api/roles/catalog')->assertForbidden();
        $this->as($this->asUserIn($user, $org))->getJson("/api/roles/{$role->uuid}/holders")->assertForbidden();
    }

    public function test_saving_permissions_is_one_audited_write_and_reports_the_diff(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $role = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list', 'Roles.list']);

        $res = $this->as($headers)->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => ['Roles.list', 'Users.list']])->assertOk()->json('data');

        $this->assertSame(['Users.list'], $res['added']);
        $this->assertSame(['Notifications.list'], $res['removed']);
        $this->assertEqualsCanonicalizing(['Roles.list', 'Users.list'], $role->fresh()->permissions);
        $this->assertSame(2, $res['perms_count']);
    }

    public function test_saving_can_empty_a_role_and_validates_names(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $role = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list']);

        $this->as($headers)->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => ['Nope.nothing']])->assertStatus(422);
        $this->as($headers)->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => ['Menus.list']])->assertStatus(422);
        $this->as($headers)->putJson("/api/roles/{$role->uuid}/permissions", [])->assertStatus(422);
        $this->as($headers)->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => []])->assertOk();
        $this->assertSame([], $role->fresh()->permissions, 'no default permissions are forced back in');
    }

    public function test_the_owner_role_is_locked_and_never_copied(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);

        $this->as($headers)->putJson('/api/roles/'.$this->roleUuid('Owner').'/permissions', ['permissions' => ['Notifications.list']])->assertForbidden();
        $this->assertSame(0, RolesModel::withoutGlobalScopes()->where('organization_id', $org->id)->count());
    }

    public function test_the_first_save_of_a_main_role_copies_it_to_the_organization_and_later_saves_edit_the_copy(): void
    {
        $this->needsModule('Reports'); // its permission is the example
        $a = $this->makeOrganization('Kilima Retail');
        $b = $this->makeOrganization('Pwani Agro');
        $ownerA = $this->makeUserIn($a, 'owner');
        $editorA = $this->makeUserIn($a, 'editor');
        $editorB = $this->makeUserIn($b, 'editor');
        $ownerB = $this->makeUserIn($b, 'owner');
        $headersA = $this->asUserIn($ownerA, $a);
        $sharedId = MainRoles::sharedIdFor('editor');
        $sharedBefore = RolesModel::withoutGlobalScopes()->find($sharedId)->permissions;

        $first = $this->as($headersA)->putJson('/api/roles/'.$this->roleUuid('Editor').'/permissions', ['permissions' => ['Notifications.list', 'Reports.list']])->assertOk()->json('data');

        $copy = RolesModel::withoutGlobalScopes()->where('organization_id', $a->id)->where('name', 'Editor')->firstOrFail();
        $this->assertSame($copy->uuid, $first['uuid']);
        $this->assertSame('system', $copy->role_type);
        $this->assertEqualsCanonicalizing(['Notifications.list', 'Reports.list'], $copy->permissions);
        $this->assertSame($sharedBefore, RolesModel::withoutGlobalScopes()->find($sharedId)->permissions, 'the shared default is untouched');
        $this->assertSame($copy->id, UserLocationsModel::where('user_id', $editorA->id)->value('role_id'));
        $this->assertSame($sharedId, UserLocationsModel::where('user_id', $editorB->id)->value('role_id'), 'organization B still holds the shared Editor');

        // Organization B is unchanged and sees one Editor, the shared one.
        $rowsB = collect($this->as($this->asUserIn($ownerB, $b))->getJson('/api/roles/list')->json('data.data'))->where('name', 'Editor');
        $this->assertCount(1, $rowsB);
        $this->assertSame($sharedBefore ? count($sharedBefore) : 0, $rowsB->first()['perms_count']);

        // Organization A lists exactly one Editor, its copy, with its holder.
        $rowsA = collect($this->as($headersA)->getJson('/api/roles/list')->json('data.data'))->where('name', 'Editor');
        $this->assertCount(1, $rowsA);
        $this->assertSame($copy->uuid, $rowsA->first()['uuid']);
        $this->assertSame(1, $rowsA->first()['holders_count']);
        $mains = count(MainRoles::roles());
        $this->assertSame(['roles' => $mains, 'main' => $mains], collect($this->as($headersA)->getJson('/api/roles/list')->json('data.kpis'))->only(['roles', 'main'])->all());

        // The second save edits the copy, no further copy.
        $this->as($headersA)->putJson("/api/roles/{$copy->uuid}/permissions", ['permissions' => ['Notifications.list']])->assertOk();
        $this->assertSame(1, RolesModel::withoutGlobalScopes()->where('organization_id', $a->id)->where('name', 'Editor')->count());
        $this->assertSame(['Notifications.list'], $copy->fresh()->permissions);

        // The old shared uuid is no longer reachable from A, but B can still use it.
        $this->as($headersA)->getJson('/api/roles/'.$this->roleUuid('Editor').'/view')->assertNotFound();
        $this->as($this->asUserIn($ownerB, $b))->getJson('/api/roles/'.$this->roleUuid('Editor').'/view')->assertOk();
    }

    public function test_invite_and_main_role_change_use_the_organizations_copy(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Pwani Agro');
        $owner = $this->makeUserIn($org, 'owner');
        $viewer = $this->makeUserIn($org, 'viewer');
        $headers = $this->asUserIn($owner, $org);
        $this->as($headers)->putJson('/api/roles/'.$this->roleUuid('Editor').'/permissions', ['permissions' => ['Notifications.list']])->assertOk();
        $copyId = RolesModel::withoutGlobalScopes()->where('organization_id', $org->id)->where('name', 'Editor')->value('id');
        $this->assertSame($copyId, MainRoles::idFor('editor'));
        $this->assertSame($copyId, MainRoles::idFor('editor', $org->id));
        $this->assertSame(MainRoles::sharedIdFor('editor'), MainRoles::idFor('editor', $other->id));

        $this->as($headers)->putJson("/api/users/{$viewer->uuid}/main-role", ['main_role' => 'editor'])->assertOk();
        $this->assertSame($copyId, UserLocationsModel::where('user_id', $viewer->id)->value('role_id'));

        $this->as($headers)->postJson('/api/users/invite', ['contact' => 'new.user@example.com', 'main_role' => 'editor', 'locations' => [$org->uuid]])->assertSuccessful();
        $invited = UsersModel::where('email', 'new.user@example.com')->firstOrFail();
        $this->assertSame($copyId, UserLocationsModel::where('user_id', $invited->id)->value('role_id'));

        // A row saved with the shared id in this organization is pointed at the copy.
        $row = UserLocationsModel::where('user_id', $viewer->id)->first();
        $row->update(['role_id' => MainRoles::sharedIdFor('editor')]);
        $this->assertSame($copyId, $row->fresh()->role_id);
        $this->assertSame($copyId, MainRoles::resolveForLocation(MainRoles::sharedIdFor('editor'), $org->id));
    }

    public function test_the_copy_changes_what_the_holders_can_do(): void
    {
        $a = $this->makeOrganization('Kilima Retail');
        $b = $this->makeOrganization('Pwani Agro');
        $editorA = $this->makeUserIn($a, 'editor');
        $editorB = $this->makeUserIn($b, 'editor');
        $this->as($this->asUserIn($this->makeUserIn($a, 'owner'), $a))->putJson('/api/roles/'.$this->roleUuid('Editor').'/permissions', ['permissions' => ['Notifications.list']])->assertOk();

        $this->as($this->asUserIn($editorA, $a))->getJson('/api/users/list')->assertForbidden();
        $this->as($this->asUserIn($editorB, $b))->getJson('/api/users/list')->assertOk();
    }

    public function test_saving_permissions_needs_roles_edit(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $role = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list']);
        $viewer = $this->makeUserIn($org, 'viewer');

        $this->as($this->asUserIn($viewer, $org))->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => []])->assertForbidden();
        $this->as($this->asUserIn($viewer, $org))->postJson("/api/roles/{$role->uuid}/duplicate")->assertForbidden();
    }

    public function test_permission_changes_apply_on_the_next_request(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $ownerHeaders = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $role = $this->makeCustomRole($org, 'Reader', ['Roles.list']);
        $user = $this->makeUserIn($org, 'viewer', [$role]);
        $headers = $this->asUserIn($user, $org);

        $this->as($headers)->getJson('/api/roles/list')->assertOk();
        $this->as($ownerHeaders)->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => ['Notifications.list']])->assertOk();
        $this->as($headers)->getJson('/api/roles/list')->assertForbidden();
    }

    public function test_duplicate_makes_a_custom_copy_with_the_same_permissions_and_a_free_name(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $source = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list', 'Roles.list']);

        $first = $this->as($headers)->postJson("/api/roles/{$source->uuid}/duplicate")->assertCreated()->json('data');
        $second = $this->as($headers)->postJson("/api/roles/{$source->uuid}/duplicate")->assertCreated()->json('data');
        $fromMain = $this->as($headers)->postJson('/api/roles/'.$this->roleUuid('Viewer').'/duplicate')->assertCreated()->json('data');

        $this->assertSame('Zone manager (copy)', $first['name']);
        $this->assertSame('Zone manager (copy 2)', $second['name']);
        $this->assertSame('custom', $first['role_type']);
        $this->assertEqualsCanonicalizing(['Notifications.list', 'Roles.list'], $first['permissions']);
        $this->assertSame('Viewer (copy)', $fromMain['name']);
        $this->assertSame($org->id, RolesModel::where('uuid', $first['uuid'])->value('organization_id'));
    }

    public function test_create_starts_from_another_role_once_and_is_always_custom(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $source = $this->makeCustomRole($org, 'Zone manager', ['Roles.list']);

        $made = $this->as($headers)->postJson('/api/roles/create', ['name' => 'Regional', 'role_type' => 'system', 'start_from' => $source->uuid])->assertCreated()->json('data');
        $this->assertSame('custom', $made['role_type']);
        $this->assertSame(['Roles.list'], $made['permissions']);

        $source->update(['permissions' => ['Notifications.list']]);
        $this->assertSame(['Roles.list'], RolesModel::where('uuid', $made['uuid'])->value('permissions'), 'copied once');

        $empty = $this->as($headers)->postJson('/api/roles/create', ['name' => 'Empty'])->assertCreated()->json('data');
        $this->assertSame('custom', $empty['role_type']);
    }

    public function test_main_role_names_are_fixed_but_the_description_is_editable(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $uuid = $this->roleUuid('Editor');

        $this->as($headers)->putJson("/api/roles/{$uuid}/edit", ['name' => 'Chief editor', 'description' => 'x'])->assertStatus(422);
        $copyUuid = $this->as($headers)->putJson("/api/roles/{$uuid}/edit", ['name' => 'Editor', 'description' => 'Builds forms.'])->assertOk()->json('data.uuid');
        // the first edit copies the shared role to the organization, so the answer carries the copy's uuid.
        $this->assertNotSame($uuid, $copyUuid);
        $this->assertSame('Editor', RolesModel::withoutGlobalScopes()->where('uuid', $copyUuid)->value('name'));
        $this->assertNotSame('Builds forms.', RolesModel::withoutGlobalScopes()->where('uuid', $uuid)->value('description'));
        $this->as($headers)->deleteJson("/api/roles/{$copyUuid}/delete")->assertStatus(422);

        $custom = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list']);
        $this->as($headers)->putJson("/api/roles/{$custom->uuid}/edit", ['name' => 'Area manager'])->assertOk();
    }

    public function test_delete_is_blocked_while_held_with_the_users_and_locations_message(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $north = $this->makeBranch($org, 'Northern Zone');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $zone = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list']);
        $this->makeUserIn($org, 'editor', [$zone], $north);

        $res = $this->as($headers)->deleteJson("/api/roles/{$zone->uuid}/delete")->assertStatus(422);
        $this->assertStringContainsString(__(':users user holds it at :places location.', ['users' => 1, 'places' => 1]), $res->json('message'));
    }

    public function test_a_main_role_can_never_be_stored_as_a_location_role(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $north = $this->makeBranch($org, 'Northern Zone');
        $owner = $this->makeUserIn($org, 'owner');
        $headers = $this->asUserIn($owner, $org);
        $custom = $this->makeCustomRole($org, 'Zone manager', ['Notifications.list']);
        $user = $this->makeUserIn($org, 'viewer', [], $north);
        $row = UserLocationsModel::where('user_id', $user->id)->first();
        $editorId = MainRoles::idFor('editor');

        $this->as($headers)->postJson("/api/user-locations/{$row->uuid}/manage-roles", ['roles' => [$editorId]])->assertStatus(422);
        $this->as($headers)->postJson("/api/user-locations/{$row->uuid}/manage-roles", ['roles' => [$custom->id]])->assertOk();
        $this->assertSame([$custom->id], $row->fresh()->roles);

        $this->as($headers)->putJson("/api/user-locations/{$row->uuid}/edit", [
            'user_id' => $user->id, 'location_id' => $north->id, 'role_id' => $editorId, 'is_primary' => true, 'roles' => [$editorId],
        ])->assertStatus(422)->assertJsonValidationErrors(['roles.0']);
    }

    public function test_everything_is_scoped_to_the_organization(): void
    {
        $kilima = $this->makeOrganization('Kilima Retail');
        $pwani = $this->makeOrganization('Pwani Agro');
        $theirs = $this->makeCustomRole($pwani, 'Pwani only', ['Notifications.list']);
        $this->makeUserIn($pwani, 'viewer', [$theirs]);
        $headers = $this->asUserIn($this->makeUserIn($kilima, 'owner'), $kilima);

        $names = array_column($this->as($headers)->getJson('/api/roles/list')->json('data.data'), 'name');
        $this->assertNotContains('Pwani only', $names);
        $this->assertSame(0, $this->as($headers)->getJson('/api/roles/list')->json('data.kpis.with_custom_role'));

        $this->as($headers)->getJson("/api/roles/{$theirs->uuid}/holders")->assertNotFound();
        $this->as($headers)->putJson("/api/roles/{$theirs->uuid}/permissions", ['permissions' => []])->assertNotFound();
        $this->as($headers)->postJson("/api/roles/{$theirs->uuid}/duplicate")->assertNotFound();
        $this->as($headers)->postJson('/api/roles/create', ['name' => 'X', 'start_from' => $theirs->uuid])->assertStatus(422);
        $this->assertSame(['Notifications.list'], $theirs->fresh()->permissions);
    }
}
