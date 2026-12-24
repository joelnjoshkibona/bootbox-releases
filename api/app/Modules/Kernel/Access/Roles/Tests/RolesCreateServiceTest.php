<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RolesCreateServiceTest extends RolesTestCase
{
    public function test_can_create_role(): void
    {
        $payload = [
            'name' => 'Test Name '.uniqid(),
            'description' => 'Test Description '.uniqid(),
            'role_type' => 'Test RoleType '.uniqid(),
            'status_id' => StatusesModel::factory()->create()->id,
        ];

        $response = $this->postJson('/api/roles/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.description', $payload['description'])
            ->assertJsonPath('data.role_type', 'custom') // only custom roles are created
            ->assertJsonPath('data.status_id', $payload['status_id'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('roles', ['name' => $payload['name']]);
    }

    /**
     * RolesCreateService::afterCreate() auto-assigns the baseline
     * Dashboard-module permission set to every new role, unioned with
     * whatever the client submitted (if anything) — a role can never be
     * created with fewer than the default set.
     */
    public function test_create_role_auto_assigns_default_dashboard_permissions(): void
    {
        $this->needsModule('Dashboard');
        $defaultPermissionIds = PermissionsModel::query()->where('module', 'Dashboard')->pluck('name')->toArray();
        $this->assertNotEmpty($defaultPermissionIds, 'Fixture expectation: at least one Dashboard-module permission must exist.');

        $rolesPermissionIds = PermissionsModel::query()->where('module', 'Roles')->pluck('name')->toArray();

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'role_type' => 'custom',
            'status_id' => StatusesModel::factory()->create()->id,
            // Deliberately omits every default (Dashboard-module) permission id.
            'permissions' => $rolesPermissionIds,
        ];

        $response = $this->postJson('/api/roles/create', $payload);

        $response->assertStatus(201)->assertJson(['status' => true]);

        $role = RolesModel::where('name', $payload['name'])->firstOrFail();
        foreach ($defaultPermissionIds as $defaultId) {
            $this->assertContains($defaultId, $role->permissions, "Default permission id {$defaultId} must survive role creation even though it was never submitted.");
        }
        foreach ($rolesPermissionIds as $submittedId) {
            $this->assertContains($submittedId, $role->permissions);
        }
    }

    /** Start empty on the New role dialog sends no permissions: the role starts with the dashboard alone. */
    public function test_an_empty_role_starts_with_the_dashboard_alone(): void
    {
        $this->needsModule('Dashboard');
        $dashboard = PermissionsModel::query()->where('module', 'Dashboard')->pluck('name')->sort()->values()->all();

        $this->postJson('/api/roles/create', ['name' => 'Empty '.uniqid()])->assertStatus(201);

        $role = RolesModel::query()->latest('id')->firstOrFail();
        $this->assertSame($dashboard, collect($role->permissions)->sort()->values()->all());
    }

    /** A permission no module declares is refused, not stored. */
    public function test_a_permission_no_module_declares_is_refused(): void
    {
        $this->postJson('/api/roles/create', ['name' => 'Unknown '.uniqid(), 'permissions' => ['Nothing.here']])
            ->assertStatus(422)->assertJsonValidationErrors(['permissions.0']);
    }

    public function test_create_role_validation_fails_with_duplicate_name(): void
    {
        $fixture = $this->createRoleFixture();

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'description' => 'Test Description '.uniqid(),
            'role_type' => 'Test RoleType '.uniqid(),
            'status_id' => StatusesModel::factory()->create()->id,
            'permissions' => ['Countries.list'],
        ];
        $payload['name'] = $fixture->name;

        $response = $this->postJson('/api/roles/create', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_cannot_create_role_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/roles/create', []);

        $response->assertStatus(403);
    }
}
