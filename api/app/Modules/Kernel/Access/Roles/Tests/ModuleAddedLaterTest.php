<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\ProductRoleDoubles\ProductModules;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A module added to a running product: the next deploy seeds it (db:migrate --seed runs db:seed) and every main role
 * gets what the new module's role_defaults give it, the platform's and the product's own, shared and organization
 * copies alike. What a role lost before (an organization's edit, a change to the shared row) stays lost, and so does
 * a new permission an organization takes away after it arrived.
 */
class ModuleAddedLaterTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $kilima;

    private LocationsModel $other;

    protected function tearDown(): void
    {
        ProductModules::reset();
        parent::tearDown();
    }

    /** The product as first deployed: module Storerooms with a main role of its own, seeded. */
    private function deployFirst(array $manifest = []): void
    {
        ProductModules::add('Storerooms', $manifest + [
            'main_roles' => ['probe_keeper' => ['name' => 'Probe keeper', 'description' => 'Keeps the storerooms.']],
            'role_defaults' => ['probe_keeper' => ['Storerooms.list'], 'editor' => ['Storerooms.list']],
        ]);
        foreach (['list', 'view'] as $action) {
            PermissionsModel::query()->create(['name' => "Storerooms.{$action}", 'title' => $action, 'module' => 'Storerooms', 'created_by_id' => UsersModel::SYSTEM]);
        }
        $this->deploy();
        $this->kilima = $this->makeOrganization('Kilima Retail');
        $this->other = $this->makeOrganization('Org B');
    }

    /** The module added later, with its own seeder, and the deploy that brings it. */
    private function addDeliveriesAndDeploy(): void
    {
        ProductModules::add('Deliveries', ['role_defaults' => [
            'editor' => ['Deliveries.list', 'Deliveries.create'],
            'viewer' => ['Deliveries.list'],
            'probe_keeper' => ['Deliveries.list', 'Deliveries.view'],
        ]], 'tests/Support/LaterModules/Deliveries');
        $this->deploy();
    }

    private function deploy(): void
    {
        ob_start(); // the system seeder echoes its progress
        try {
            $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        } finally {
            ob_end_clean();
        }
    }

    private function shared(string $name): array
    {
        return (array) CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->whereNull('organization_id')
            ->where('role_type', 'system')->where('name', $name)->value('permissions'));
    }

    private function copyOf(LocationsModel $organization, string $name): array
    {
        return (array) CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->where('organization_id', $organization->id)
            ->where('role_type', 'system')->where('name', $name)->value('permissions'));
    }

    /** An organization's admin edits a main role on the role screen: the organization gets its own copy without these. */
    private function removeFrom(LocationsModel $organization, string $name, array $remove): void
    {
        $previous = CurrentOrganization::instance()->get();
        CurrentOrganization::instance()->set($organization);
        $role = RolesModel::withoutGlobalScopes()->findOrFail(MainRoles::idFor(RolesModel::keyFor($name), $organization->id));
        MainRoles::saveSet($role, array_values(array_diff((array) $role->permissions, $remove)), null);
        CurrentOrganization::instance()->set($previous);
        app(EffectivePermissionService::class)->bump();
    }

    private function allows(UsersModel $user, LocationsModel $organization, string $permission): bool
    {
        return app(EffectivePermissionService::class)->allows($user, $permission, null, $organization->id);
    }

    public function test_every_main_role_gets_a_later_modules_defaults_and_keeps_what_was_taken_away(): void
    {
        $this->deployFirst();
        $this->removeFrom($this->kilima, 'Editor', ['Media.list']);
        $this->removeFrom($this->kilima, 'Probe keeper', ['Notifications.list']);
        $this->removeFrom($this->kilima, 'Admin', ['Users.delete']);
        CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->findOrFail(MainRoles::sharedIdFor(RolesModel::VIEWER))
            ->update(['permissions' => array_values(array_diff($this->shared('Viewer'), ['Reports.list']))]));
        $editor = $this->makeUserIn($this->other, RolesModel::EDITOR);
        $keeper = $this->makeUserIn($this->kilima, 'probe_keeper');
        $this->assertFalse($this->allows($editor, $this->other, 'Deliveries.create'), 'before: the module is not there');

        $this->addDeliveriesAndDeploy();

        // the shared rows, as every organization without its own copy sees them
        $this->assertContains('Deliveries.create', $this->shared('Editor'));
        $this->assertNotContains('Deliveries.delete', $this->shared('Editor'), 'only what role_defaults give');
        $this->assertContains('Deliveries.list', $this->shared('Viewer'));
        $this->assertNotContains('Reports.list', $this->shared('Viewer'), 'taken away before the module came: stays away');
        $this->assertContains('Deliveries.view', $this->shared('Probe keeper'), "the product's own main role");
        $this->assertContains('Deliveries.delete', $this->shared('Admin'));
        $this->assertContains('Deliveries.delete', $this->shared('Owner'));

        // the organization's own copies get them too and keep their edits
        $this->assertContains('Deliveries.create', $this->copyOf($this->kilima, 'Editor'));
        $this->assertNotContains('Media.list', $this->copyOf($this->kilima, 'Editor'));
        $this->assertContains('Deliveries.view', $this->copyOf($this->kilima, 'Probe keeper'));
        $this->assertNotContains('Notifications.list', $this->copyOf($this->kilima, 'Probe keeper'));
        $this->assertContains('Deliveries.delete', $this->copyOf($this->kilima, 'Admin'));
        $this->assertNotContains('Users.delete', $this->copyOf($this->kilima, 'Admin'));

        // and the users holding them can use it at once (the permission cache moved on)
        $this->assertTrue($this->allows($editor, $this->other, 'Deliveries.create'));
        $this->assertTrue($this->allows($keeper, $this->kilima, 'Deliveries.view'));

        // a new permission the organization takes away after it arrived is not given back by the next deploy
        $this->removeFrom($this->kilima, 'Editor', ['Deliveries.create']);
        $this->deploy();
        $this->assertNotContains('Deliveries.create', $this->copyOf($this->kilima, 'Editor'));
        $this->assertContains('Deliveries.create', $this->shared('Editor'));
    }

    public function test_an_admin_whose_platform_permissions_the_product_sets_gets_the_whole_later_module(): void
    {
        $this->deployFirst(['core_permissions' => ['admin' => ['Users.list']]]);
        $this->removeFrom($this->kilima, 'Admin', ['Storerooms.view']);

        $this->addDeliveriesAndDeploy();

        $this->assertContains('Deliveries.delete', $this->shared('Admin'), "every permission of the product's modules");
        $this->assertNotContains('Users.create', $this->shared('Admin'), 'and of the platform only the list the product sets');
        $this->assertContains('Deliveries.delete', $this->copyOf($this->kilima, 'Admin'));
        $this->assertNotContains('Storerooms.view', $this->copyOf($this->kilima, 'Admin'));
        $this->assertNotContains('Users.create', $this->copyOf($this->kilima, 'Admin'));
    }
}
