<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleResolver;
use Illuminate\Support\Facades\Gate;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The organization's own Activity page (ActivityLogs.list / .view): the organization's data, held by Owner and Admin, never another organization's rows. */
class OrganizationActivityTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $mlimani;

    private LocationsModel $kaskazini;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mlimani = $this->makeOrganization('Mlimani');
        $this->kaskazini = $this->makeOrganization('Kaskazini');
    }

    /** A request as a different user than the last one: the auth guard keeps the previous user otherwise. */
    private function get_(string $url, array $headers)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson($url, $headers);
    }

    private function post_(string $url, array $data, array $headers)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson($url, $data, $headers);
    }

    private function log(LocationsModel $org, array $attributes = []): ActivityLogsModel
    {
        return ActivityLogsModel::create($attributes + [
            'request_id' => 'r-'.uniqid(), 'module' => 'RolesModel', 'action' => 'create', 'type' => 'SYS_LOG', 'message' => 'create',
            'new_data' => json_encode(['name' => 'Auditors']), 'user_id' => null, 'organization_id' => $org->id,
        ])->fresh();
    }

    public function test_owner_and_admin_read_the_list_and_an_entry_editor_and_viewer_are_refused(): void
    {
        $entry = $this->log($this->mlimani);

        foreach (['owner', 'admin'] as $role) {
            $headers = $this->asUserIn($this->makeUserIn($this->mlimani, $role), $this->mlimani);
            $this->get_('/api/activity/list', $headers)->assertOk();
            $this->get_("/api/activity/{$entry->uuid}/view", $headers)->assertOk();
        }
        foreach (['editor', 'viewer'] as $role) {
            $headers = $this->asUserIn($this->makeUserIn($this->mlimani, $role), $this->mlimani);
            $this->get_('/api/activity/list', $headers)->assertForbidden();
            $this->get_("/api/activity/{$entry->uuid}/view", $headers)->assertForbidden();
        }
    }

    public function test_a_reseed_gives_the_permissions_to_owner_and_admin_including_an_admin_copy_of_an_existing_organization(): void
    {
        // An organization whose Admin copy was made (and saved) before the permissions existed.
        $admin = $this->makeUserIn($this->mlimani, 'admin');
        $copy = CurrentOrganization::instance()->run($this->mlimani, fn () => MainRoles::saveSet(RolesModel::find(MainRoles::idFor('admin')), ['Notifications.list'], null));
        CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->whereKey($copy->id)->update(['removed_permissions' => json_encode([])]));
        app(EffectivePermissionService::class)->bump();

        $headers = $this->asUserIn($admin, $this->mlimani);
        $this->get_('/api/activity/list', $headers)->assertForbidden();

        MainRoles::syncPermissions();

        $this->get_('/api/activity/list', $headers)->assertOk();
        $fresh = $this->makeOrganization('Fresh');
        $this->get_('/api/activity/list', $this->asUserIn($this->makeUserIn($fresh, 'owner'), $fresh))->assertOk();
        foreach (['Editor', 'Viewer'] as $name) {
            $this->assertNotContains('ActivityLogs.list', MainRoles::permissionNames(MainRoles::ROLES[strtolower($name)][2]));
        }
    }

    public function test_an_organization_never_sees_another_organizations_rows(): void
    {
        $mine = $this->log($this->mlimani, ['new_data' => json_encode(['name' => 'Mine'])]);
        $theirs = $this->log($this->kaskazini, ['new_data' => json_encode(['name' => 'Theirs'])]);
        $platform = $this->log($this->mlimani, ['organization_id' => null, 'new_data' => json_encode(['name' => 'Platform'])]);
        $headers = $this->asUserIn($this->makeUserIn($this->mlimani, 'owner'), $this->mlimani);

        $rows = $this->get_('/api/activity/list', $headers)->assertOk()->json('data.data');
        $this->assertSame([$mine->uuid], array_column($rows, 'uuid'));

        $this->get_("/api/activity/{$theirs->uuid}/view", $headers)->assertNotFound();
        $this->get_("/api/activity/{$platform->uuid}/view", $headers)->assertNotFound();
        $this->get_("/api/activity/{$mine->uuid}/view", $headers)->assertOk();

        // The other organization reads its own, only.
        $other = $this->asUserIn($this->makeUserIn($this->kaskazini, 'owner'), $this->kaskazini);
        $this->assertSame([$theirs->uuid], array_column($this->get_('/api/activity/list', $other)->json('data.data'), 'uuid'));
        $this->get_("/api/activity/{$mine->uuid}/view", $other)->assertNotFound();
    }

    public function test_a_filter_cannot_reach_another_organizations_rows(): void
    {
        $this->log($this->kaskazini, ['module' => 'FormsModel']);
        $headers = $this->asUserIn($this->makeUserIn($this->mlimani, 'owner'), $this->mlimani);

        $rows = $this->post_('/api/activity/list', ['filters' => ['module' => ['operator' => 'eq', 'value' => 'FormsModel']]], $headers)->assertOk()->json('data.data');
        $this->assertSame([], $rows);
        $this->post_('/api/activity/list', ['filters' => ['organization_id' => ['operator' => 'eq', 'value' => $this->kaskazini->id]]], $headers)->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_the_developer_reads_another_organizations_activity(): void
    {
        $developer = UsersModel::find(UsersModel::DEVELOPER);
        $this->log($this->mlimani);
        $this->log($this->kaskazini);

        // the developer holds every permission everywhere, but still sees only the organization it is in.
        $this->get_('/api/activity/list', $this->asUserIn($developer, $this->mlimani))->assertOk()->assertJsonCount(1, 'data.data');
    }

    public function test_rows_carry_a_summary_user_and_icon(): void
    {
        $owner = $this->makeUserIn($this->mlimani, 'owner', userAttributes: ['name' => 'Asha Mwanga']);
        $this->log($this->mlimani, ['user_id' => $owner->id, 'action' => 'delete', 'old_data' => json_encode(['name' => 'Old Branch']), 'new_data' => null]);
        $headers = $this->asUserIn($owner, $this->mlimani);

        $json = $this->get_('/api/activity/list', $headers)->assertOk();
        $row = $json->json('data.data.0');

        $this->assertSame(['uuid', 'module', 'module_label', 'action', 'icon', 'summary', 'what', 'message', 'user', 'created_at'], array_keys($row));
        $this->assertSame(['Deleted role', 'Old Branch', trim('Trash2'), 'Role'], [$row['summary'], $row['what'], $row['icon'], $row['module_label']]);
        $this->assertSame(['uuid' => $owner->uuid, 'name' => 'Asha Mwanga'], $row['user']);
        $this->assertNotFalse(strtotime($row['created_at']));
        $this->assertSame('search', $json->json('data.filterFields.0.key'));
        $this->assertSame(['search', 'module', 'action', 'user_id', 'created_at'], array_column($json->json('data.filterFields'), 'key'));
        $this->assertArrayHasKey('meta', $json->json('data'));
    }

    public function test_filters_search_and_sort(): void
    {
        $owner = $this->makeUserIn($this->mlimani, 'owner');
        $headers = $this->asUserIn($owner, $this->mlimani);
        $a = $this->log($this->mlimani, ['module' => 'FormsModel', 'action' => 'update', 'message' => 'published the form', 'user_id' => $owner->id, 'created_at' => now()->subDays(3)]);
        $b = $this->log($this->mlimani, ['module' => 'RolesModel', 'action' => 'create', 'message' => 'create', 'created_at' => now()->subDay()]);
        $uuids = fn ($body) => array_column($this->post_('/api/activity/list', $body, $headers)->assertOk()->json('data.data'), 'uuid');

        $this->assertSame([$b->uuid, $a->uuid], $uuids([]), 'newest first by default');
        $this->assertSame([$a->uuid, $b->uuid], $uuids(['params' => ['sort' => 'created_at', 'order' => 'asc']]));
        $this->assertSame([$a->uuid], $uuids(['filters' => ['module' => ['operator' => 'eq', 'value' => 'FormsModel']]]));
        $this->assertSame([$b->uuid], $uuids(['filters' => ['action' => ['operator' => 'eq', 'value' => 'create']]]));
        $this->assertSame([$a->uuid], $uuids(['filters' => ['user_id' => ['operator' => 'eq', 'value' => $owner->id]]]));
        $this->assertSame([$a->uuid], $uuids(['filters' => ['search' => ['operator' => 'contains', 'value' => 'published']]]));
        $this->assertSame([$b->uuid], $uuids(['filters' => ['search' => ['operator' => 'contains', 'value' => 'Roles']]]));
        $this->assertSame([$b->uuid], $uuids(['filters' => ['created_at' => ['operator' => 'between', 'value' => [now()->subDays(2)->toDateString(), now()->toDateString()]]]]));
    }

    public function test_the_view_decodes_the_data_and_lists_the_changes_of_an_update(): void
    {
        $entry = $this->log($this->mlimani, [
            'action' => 'update', 'module' => 'LocationsModel', 'message' => 'update',
            'old_data' => json_encode(['id' => 7, 'name' => 'Old', 'status' => 'active', 'updated_at' => '2026-01-01']),
            'new_data' => json_encode(['id' => 7, 'name' => 'New', 'status' => 'active', 'updated_at' => '2026-02-02']),
        ]);
        $headers = $this->asUserIn($this->makeUserIn($this->mlimani, 'owner'), $this->mlimani);

        $data = $this->get_("/api/activity/{$entry->uuid}/view", $headers)->assertOk()->json('data');

        $this->assertSame('Updated location', $data['summary']);
        $this->assertSame('Old', $data['old_data']['name']);
        $this->assertSame('New', $data['new_data']['name']);
        $this->assertSame([['field' => 'name', 'old' => 'Old', 'new' => 'New']], $data['changes']);
        $this->assertArrayNotHasKey('request_id', $data);
    }

    public function test_the_view_of_a_create_has_no_changes_and_a_null_old_data(): void
    {
        $entry = $this->log($this->mlimani);
        $headers = $this->asUserIn($this->makeUserIn($this->mlimani, 'admin'), $this->mlimani);

        $data = $this->get_("/api/activity/{$entry->uuid}/view", $headers)->assertOk()->json('data');

        $this->assertNull($data['old_data']);
        $this->assertSame(['name' => 'Auditors'], $data['new_data']);
        $this->assertSame([], $data['changes']);
    }

    public function test_the_activity_menu_is_the_first_leaf_of_monitoring_for_an_owner_but_hidden_from_an_editor(): void
    {
        $leaf = MenusModel::query()->where('title', 'Activity')->first();
        $this->assertSame(['Activity', 'activity', 'Activity', 'Monitoring'], [$leaf->title, $leaf->url, $leaf->icon, $leaf->group_label]);

        $visible = function (string $role) {
            $headers = $this->asUserIn($this->makeUserIn($this->mlimani, $role), $this->mlimani);

            return collect($this->get_('/api/menus/mine', $headers)->assertOk()->json('data'))
                ->flatMap(fn ($menu) => $menu['children'] ?? [])->where('permission', 'ActivityLogs.list')->first()['visible'] ?? null;
        };
        $this->assertTrue($visible('owner'));
        $this->assertFalse($visible('editor'));
    }

    public function test_a_column_the_model_hides_from_the_reader_is_not_in_the_entry_either(): void
    {
        $costs = new class extends RolesModel
        {
            public function getHidden(): array
            {
                return Gate::allows('permission', ['Roles.delete']) ? [] : ['cost'];
            }
        };
        $cache = new \ReflectionProperty(ModuleResolver::class, 'modelCache');
        $before = $cache->getValue();
        $cache->setValue(null, ['Roles' => $costs::class] + $before);
        $entry = $this->log($this->mlimani, ['action' => 'update', 'old_data' => json_encode(['name' => 'A', 'cost' => 5]), 'new_data' => json_encode(['name' => 'B', 'cost' => 9])]);
        $owner = $this->makeUserIn($this->mlimani, 'owner');
        $read = fn () => $this->get_("/api/activity/{$entry->uuid}/view", $this->asUserIn($owner, $this->mlimani))->assertOk()->json('data');

        try {
            $this->assertEqualsCanonicalizing(['name', 'cost'], array_column($read()['changes'], 'field')); // MySQL hands a JSON object's keys back in its own order
            CurrentOrganization::instance()->run($this->mlimani, fn () => MainRoles::saveSet(RolesModel::find(MainRoles::idFor('owner')), ['ActivityLogs.list', 'ActivityLogs.view'], null));
            app(EffectivePermissionService::class)->bump();
            $seen = $read();
        } finally {
            $cache->setValue(null, $before);
        }
        $this->assertSame([['name'], ['name' => 'A'], ['name' => 'B']], [array_column($seen['changes'], 'field'), $seen['old_data'], $seen['new_data']]);
    }

    public function test_a_line_models_hidden_column_is_left_out_too(): void
    {
        // a document's line: a model in its module's folder whose name is not the module's
        if (! class_exists('App\\Modules\\Kernel\\Access\\Roles\\RolesLineModel')) {
            eval('namespace App\\Modules\\Kernel\\Access\\Roles; class RolesLineModel extends RolesModel { protected $hidden = ["cost"]; }');
        }
        $entry = $this->log($this->mlimani, ['module' => 'RolesLineModel', 'action' => 'update', 'old_data' => json_encode(['qty' => 1, 'cost' => 5]), 'new_data' => json_encode(['qty' => 2, 'cost' => 9])]);
        $seen = $this->get_("/api/activity/{$entry->uuid}/view", $this->asUserIn($this->makeUserIn($this->mlimani, 'owner'), $this->mlimani))->assertOk()->json('data');

        $this->assertSame([['qty'], ['qty' => 1], ['qty' => 2]], [array_column($seen['changes'], 'field'), $seen['old_data'], $seen['new_data']]);
    }
}
