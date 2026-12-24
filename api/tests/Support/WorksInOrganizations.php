<?php

namespace Tests\Support;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * Helpers for tests that act as real members of an organization: a member holds a main role
 * (the seeded Owner / Admin / Editor / Viewer) on a primary row inside it, optionally plus
 * custom roles, and signs in with a real Sanctum token (what "View as" binds to).
 */
trait WorksInOrganizations
{
    protected function makeOrganization(string $name): LocationsModel
    {
        return CurrentOrganization::instance()->outside(fn () => LocationsModel::factory()->root()->create(['name' => $name]));
    }

    protected function makeBranch(LocationsModel $parent, string $name, array $attributes = []): LocationsModel
    {
        return CurrentOrganization::instance()->run(
            $parent->organization_id ?? $parent->id,
            fn () => LocationsModel::factory()->create(['name' => $name, 'parent_id' => $parent->id] + $attributes)
        );
    }

    /** @param  string[]  $permissions  permission names */
    protected function makeCustomRole(LocationsModel $organization, string $name, array $permissions): RolesModel
    {
        return CurrentOrganization::instance()->run($organization->organization_id ?? $organization->id, fn () => RolesModel::create([
            'name' => $name, 'role_type' => 'custom', 'status_id' => StatusesModel::ACTIVE,
            'permissions' => PermissionsModel::whereIn('name', $permissions)->pluck('name')->all(),
            'created_by_id' => UsersModel::SYSTEM,
        ])->fresh());
    }

    /** A member of $organization with the main role (owner | admin | editor | viewer), assigned at $location (default: the root). */
    protected function makeMember(LocationsModel $organization, string $mainRole, array $customRoles = [], ?LocationsModel $location = null, array $userAttributes = []): UsersModel
    {
        $user = UsersModel::factory()->create($userAttributes);

        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => ($location ?? $organization)->id,
            'role_id' => MainRoles::idFor($mainRole),
            'is_primary' => true,
            'roles' => array_map(fn (RolesModel $role) => $role->id, $customRoles),
            'created_by_id' => UsersModel::SYSTEM,
        ]);

        return $user;
    }

    /** Headers for a request as $user on a real token, inside $organization. */
    protected function asMember(UsersModel $user, LocationsModel $organization, ?string $token = null): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $user->createToken('test')->plainTextToken),
            'X-Organization' => $organization->slug,
            'Accept' => 'application/json',
        ];
    }
}
