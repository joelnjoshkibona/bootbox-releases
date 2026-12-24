<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** main roles are copied per organization on first edit and the copies keep receiving new seeded permissions. */
class MainRoleCopiesTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $a;

    private LocationsModel $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeOrganization('Org A');
        $this->b = $this->makeOrganization('Org B');
    }

    private function shared(string $name): RolesModel
    {
        return CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('name', $name)->firstOrFail());
    }

    private function copy(LocationsModel $org, string $name): ?RolesModel
    {
        return CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->where('organization_id', $org->id)->where('name', $name)->first());
    }

    private function description(LocationsModel $org, UsersModel $admin, string $uuid): ?string
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson("/api/roles/{$uuid}/view", $this->asUserIn($admin, $org))->json('data.description');
    }

    public function test_editing_a_shared_main_role_description_is_per_organization(): void
    {
        $original = $this->shared('Editor');
        $adminA = $this->makeUserIn($this->a, 'admin');
        $adminB = $this->makeUserIn($this->b, 'admin');
        $name = fn ($d) => ['name' => 'Editor', 'description' => $d];

        $this->app['auth']->forgetGuards();
        $res = $this->putJson("/api/roles/{$original->uuid}/edit", $name('A text'), $this->asUserIn($adminA, $this->a))->assertOk();
        $copy = $this->copy($this->a, 'Editor');
        $this->assertNotNull($copy);
        $this->assertSame($copy->uuid, $res->json('data.uuid'));
        $this->assertNotSame($original->uuid, $copy->uuid);
        $this->assertSame($original->fresh()->description, $this->shared('Editor')->description);
        $this->assertSame($original->permissions, $copy->permissions);
        $this->assertSame('A text', $this->description($this->a, $adminA, $copy->uuid));
        $this->assertSame($original->description, $this->description($this->b, $adminB, $original->uuid));

        $this->app['auth']->forgetGuards();
        $this->putJson("/api/roles/{$copy->uuid}/edit", $name('A again'), $this->asUserIn($adminA, $this->a))->assertOk();
        $this->assertSame('A again', $copy->fresh()->description);
        $this->assertSame(1, CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->where('organization_id', $this->a->id)->where('name', 'Editor')->count()));
    }

    public function test_the_owner_role_cannot_be_edited(): void
    {
        $owner = $this->shared('Owner');
        $adminA = $this->makeUserIn($this->a, 'admin');
        $this->putJson("/api/roles/{$owner->uuid}/edit", ['name' => 'Owner', 'description' => 'x'], $this->asUserIn($adminA, $this->a))->assertStatus(403);
        $this->assertNull($this->copy($this->a, 'Owner'));
    }

    private function seedNewPermission(string $name): void
    {
        PermissionsModel::create(['name' => $name, 'module' => explode('.', $name)[0], 'title' => $name, 'description' => $name, 'created_by_id' => UsersModel::SYSTEM]);
    }

    public function test_copies_gain_new_permissions_unless_the_organization_removed_them(): void
    {
        $adminA = $this->makeUserIn($this->a, 'admin');
        $headers = $this->asUserIn($adminA, $this->a);
        $editor = $this->shared('Editor');
        $removedByOrg = $editor->permissions[0];
        $kept = array_values(array_diff($editor->permissions, [$removedByOrg]));

        foreach (['Editor', 'Viewer', 'Admin'] as $n) {
            $role = $this->shared($n);
            $set = $n === 'Editor' ? $kept : $role->permissions;
            $this->putJson("/api/roles/{$role->uuid}/permissions", ['permissions' => $set], $headers)->assertOk();
        }
        $this->assertSame([$removedByOrg], $this->copy($this->a, 'Editor')->removed_permissions);

        // Seed: the catalog grows; the shared Editor gains one, plus a platform Menus permission.
        $this->seedNewPermission('Gizmos.list');
        $this->seedNewPermission('Menus.gizmo');
        $this->shared('Editor')->update(['permissions' => array_merge($editor->permissions, ['Gizmos.list'])]);
        MainRoles::syncPermissions();

        $this->assertContains('Gizmos.list', $this->copy($this->a, 'Admin')->permissions);
        $this->assertNotContains('Menus.gizmo', $this->copy($this->a, 'Admin')->permissions);
        $editorCopy = $this->copy($this->a, 'Editor')->permissions;
        $this->assertContains('Gizmos.list', $editorCopy);
        $this->assertNotContains($removedByOrg, $editorCopy);
        $this->assertNotContains('Menus.gizmo', $editorCopy);
        $this->assertNotContains('Gizmos.list', $this->copy($this->a, 'Viewer')->permissions);
        $this->assertNull($this->copy($this->b, 'Editor'));
    }
}
