<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Setting a role to Inactive switches off what it grants. The permission gate
 * (EffectivePermissionService) and the profile's permission list
 * (ViewProfileService) loaded roles without looking at their status, so an Inactive role kept
 * granting every permission it listed. Direct grants on the assignment are unaffected.
 */
class InactiveRolesGrantNothingTest extends TestCase
{
    private function userWithRole(string $statusId): UsersModel
    {
        $role = RolesModel::factory()->create(['status_id' => $statusId, 'permissions' => ['Countries.list']]);
        $user = UsersModel::factory()->create(['status_id' => StatusesModel::ACTIVE]);
        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id'),
            'role_id' => $role->id,
            'is_primary' => true,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        return $user;
    }

    public function test_an_active_role_grants_its_permissions(): void
    {
        Sanctum::actingAs($this->userWithRole(StatusesModel::ACTIVE));

        $this->getJson('/api/countries/list')->assertOk();
        $this->assertContains('Countries.list', $this->getJson('/api/profile')->json('data.permissions'));
    }

    public function test_an_inactive_role_grants_nothing_on_the_server_or_in_the_profile(): void
    {
        Sanctum::actingAs($this->userWithRole(StatusesModel::INACTIVE));

        $this->getJson('/api/countries/list')->assertForbidden();
        $this->assertNotContains('Countries.list', $this->getJson('/api/profile')->json('data.permissions'));
    }
}
