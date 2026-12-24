<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use Tests\Support\WorksInOrganizations;

/** Menu Management: the gear popup's rules, the two-level reorder and the access simulator. */
class MenusPlatformTest extends MenusTestCase
{
    use WorksInOrganizations;

    private function parent(array $extra = []): MenusModel
    {
        return $this->createMenuFixture(['display_mode' => 'dropdown', 'url' => null, 'title' => 'Section '.uniqid()] + $extra);
    }

    private function leaf(MenusModel $parent, string $permission = 'Reports.list', array $extra = []): MenusModel
    {
        return $this->createMenuFixture(['parent_id' => $parent->id, 'permission' => $permission] + $extra);
    }

    public function test_edit_takes_display_mode_animation_and_group_label(): void
    {
        $parent = $this->parent();
        $leaf = $this->leaf($parent);

        $this->putJson("/api/menus/{$parent->uuid}/edit", ['title' => 'Sec', 'display_mode' => 'panel', 'animation' => 'slide'])
            ->assertOk()->assertJsonPath('data.display_mode', 'panel')->assertJsonPath('data.animation', 'slide');
        $this->putJson("/api/menus/{$leaf->uuid}/edit", ['title' => 'Reports', 'permission' => 'Logs.list', 'group_label' => 'Monitoring'])
            ->assertOk()->assertJsonPath('data.group_label', 'Monitoring')->assertJsonPath('data.permission', 'Logs.list');
    }

    public function test_animation_must_suit_the_mode_and_group_labels_are_for_children(): void
    {
        $parent = $this->parent();
        $leaf = $this->leaf($parent);

        $this->putJson("/api/menus/{$parent->uuid}/edit", ['title' => 'Sec', 'animation' => 'slide'])->assertStatus(422)->assertJsonValidationErrors('animation');
        $this->putJson("/api/menus/{$parent->uuid}/edit", ['title' => 'Sec', 'display_mode' => 'section', 'animation' => 'stagger'])->assertStatus(422)->assertJsonValidationErrors('animation');
        $this->putJson("/api/menus/{$parent->uuid}/edit", ['title' => 'Sec', 'group_label' => 'Nope'])->assertStatus(422)->assertJsonValidationErrors('group_label');
        $this->putJson("/api/menus/{$parent->uuid}/edit", ['title' => 'Sec', 'display_mode' => 'wall'])->assertStatus(422)->assertJsonValidationErrors('display_mode');
        $this->putJson("/api/menus/{$leaf->uuid}/edit", ['title' => 'Rep', 'display_mode' => 'panel'])->assertStatus(422)->assertJsonValidationErrors('display_mode');
        $this->putJson("/api/menus/{$leaf->uuid}/edit", ['title' => 'Rep', 'animation' => 'fade'])->assertStatus(422)->assertJsonValidationErrors('animation');
    }

    public function test_parents_stay_top_level_and_hold_no_permission(): void
    {
        $one = $this->parent();
        $two = $this->parent();
        $this->leaf($one);

        $this->putJson("/api/menus/{$one->uuid}/edit", ['title' => 'One', 'parent_id' => $two->id])->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->putJson("/api/menus/{$one->uuid}/edit", ['title' => 'One', 'permission' => 'Reports.list'])->assertStatus(422)->assertJsonValidationErrors('permission');
    }

    public function test_a_page_needs_exactly_one_existing_permission(): void
    {
        $leaf = $this->leaf($this->parent());

        $this->putJson("/api/menus/{$leaf->uuid}/edit", ['title' => 'Rep', 'permission' => null])->assertStatus(422)->assertJsonValidationErrors('permission');
        $this->putJson("/api/menus/{$leaf->uuid}/edit", ['title' => 'Rep', 'permission' => ['Reports.list', 'Logs.list']])->assertStatus(422)->assertJsonValidationErrors('permission');
        $this->putJson("/api/menus/{$leaf->uuid}/edit", ['title' => 'Rep', 'permission' => 'Nothing.here'])->assertStatus(422)->assertJsonValidationErrors('permission');
    }

    public function test_configuration_cannot_be_hidden(): void
    {
        $config = MenusModel::query()->whereNull('parent_id')->where('title', 'Configuration')->firstOrFail();
        $reports = MenusModel::query()->where('url', 'reports')->firstOrFail();

        $this->putJson("/api/menus/{$config->uuid}/edit", ['is_active' => false])->assertStatus(422)->assertJsonValidationErrors('is_active');
        $this->putJson("/api/menus/{$reports->uuid}/edit", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_reorder_keeps_two_levels_and_saves_group_labels(): void
    {
        $one = $this->parent();
        $two = $this->parent();
        $leaf = $this->leaf($one);

        $this->postJson('/api/menus/reorder', ['entries' => [['id' => $leaf->id, 'parent_id' => $two->id, 'position' => 0, 'group_label' => 'Monitoring']]])->assertOk();
        $this->assertDatabaseHas('menus', ['id' => $leaf->id, 'parent_id' => $two->id, 'group_label' => 'Monitoring']);

        // A parent cannot become a child, and a child cannot hold a child.
        $this->postJson('/api/menus/reorder', ['entries' => [['id' => $one->id, 'parent_id' => $two->id, 'position' => 0]]])->assertStatus(422)->assertJsonPath('data.code', 'DEPTH');
        $other = $this->createMenuFixture(['title' => 'Other', 'permission' => 'Reports.list']);
        $this->postJson('/api/menus/reorder', ['entries' => [['id' => $other->id, 'parent_id' => $leaf->id, 'position' => 0]]])->assertStatus(422)->assertJsonPath('data.code', 'DEPTH');
    }

    public function test_the_management_list_includes_hidden_menus_but_the_sidebar_list_does_not(): void
    {
        $hidden = $this->createMenuFixture(['title' => 'Hidden one', 'is_active' => false, 'permission' => 'Reports.list']);
        $uuids = fn (array $tree) => collect($tree)->flatMap(fn ($n) => array_merge([$n['uuid']], array_column($n['children'], 'uuid')))->all();

        $this->assertContains($hidden->uuid, $uuids($this->getJson('/api/menus/list-all')->assertOk()->json('data')));
        $this->assertNotContains($hidden->uuid, $uuids($this->getJson('/api/menus/list')->assertOk()->json('data')));
    }

    public function test_the_activity_history_is_available(): void
    {
        $menu = $this->createMenuFixture(['permission' => 'Reports.list']);
        $this->putJson("/api/menus/{$menu->uuid}/edit", ['title' => 'Renamed'])->assertOk();

        $this->getJson("/api/menus/{$menu->uuid}/activity")->assertOk();
    }

    public function test_the_access_simulator_answers_for_a_role_and_for_a_user(): void
    {
        $this->needsModule('Calendar');
        $this->needsModule('Dashboard');
        $org = Organizations::find($this->organizationId());
        $viewer = $this->makeUserIn($org, 'viewer');
        $headers = ['X-Organization' => $org->slug];
        $viewerRole = RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('name', 'Viewer')->firstOrFail();
        $reports = MenusModel::query()->where('url', 'reports')->firstOrFail();
        $logs = MenusModel::query()->where('url', 'logs')->firstOrFail();
        $system = MenusModel::query()->whereNull('parent_id')->where('title', 'System')->firstOrFail();
        $config = MenusModel::query()->whereNull('parent_id')->where('title', 'Configuration')->firstOrFail();

        $byRole = $this->withHeaders($headers)->getJson('/api/menus/access-check?role_uuid='.$viewerRole->uuid)->assertOk()->json('data');
        $visible = collect($byRole['menus'])->pluck('visible', 'uuid');
        $this->assertTrue($visible[$reports->uuid]);
        $this->assertFalse($visible[$logs->uuid]);
        $this->assertTrue($visible[$system->uuid]); // Notifications shows, so the parent does
        $this->assertFalse($visible[$config->uuid]); // no child shows, so the parent is hidden
        $this->assertSame(MenusModel::query()->whereNull('parent_id')->count(), $byRole['summary']['total_top']);
        $this->assertGreaterThan(0, $byRole['summary']['visible_top']);
        $this->assertLessThan($byRole['summary']['total_top'], $byRole['summary']['visible_top']);

        $byUser = $this->withHeaders($headers)->getJson('/api/menus/access-check?user_uuid='.$viewer->uuid)->assertOk()->json('data');
        $this->assertSame($byRole['summary'], $byUser['summary']);
        $this->assertSame('user', $byUser['subject']['kind']);
    }

    public function test_the_simulator_rejects_ambiguous_input_and_other_organizations_users(): void
    {
        $org = Organizations::find($this->organizationId());
        $other = $this->makeOrganization('Pwani Agro Dealers');
        $stranger = $this->makeUserIn($other, 'owner');
        $headers = ['X-Organization' => $org->slug];

        $this->withHeaders($headers)->getJson('/api/menus/access-check')->assertStatus(422);
        $this->withHeaders($headers)->getJson('/api/menus/access-check?role_uuid=a&user_uuid=b')->assertStatus(422);
        $this->withHeaders($headers)->getJson('/api/menus/access-check?user_uuid='.$stranger->uuid)->assertStatus(404);
    }

    public function test_menu_management_is_not_held_by_an_organization_owner(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $this->app['auth']->forgetGuards(); // setUp signs the developer in, who holds everything

        $this->withHeaders($owner)->getJson('/api/menus/access-check?role_uuid=x')->assertForbidden();
        $this->withHeaders($owner)->getJson('/api/menus/list-all')->assertForbidden();
        $this->withHeaders($owner)->postJson('/api/menus/reorder', ['entries' => []])->assertForbidden();
    }
}
