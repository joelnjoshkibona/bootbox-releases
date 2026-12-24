<?php

namespace Tests\Support;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;

/**
 * Shared "user with a permission-less role" helper for every generated
 * module test.
 *
 * Extracted from generator-engine's PhpUnitTestGenerator, which used to
 * emit this identical body into every module's own CrudTest.php. Once that
 * generator started writing one file per Service/delegation/action key
 * instead of a single monolithic file, duplicating this into every split
 * file would have meant N copies of the same generic logic per module. It
 * carries no module-specific state, so it belongs here once, not generated
 * per module.
 *
 * ApplicationServiceProvider::hasPermission() resolves a permission name to
 * an id via PermissionsModel, then walks the user's userLocations rows;
 * each row's role must contain that id in its own `permissions` JSON array
 * or the check fails closed. An empty `permissions` array therefore denies
 * every permission unconditionally, so this single helper needs no
 * per-permission-name lookup and works identically for every CRUD/
 * delegation/action forbidden-test across every module.
 */
trait ActsWithoutPermission
{
    protected function actingAsUserWithoutPermission(): UsersModel
    {
        $role = RolesModel::factory()->create(['permissions' => []]);
        $user = UsersModel::factory()->create();

        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => 1,
            'is_primary' => true,
            'role_id' => $role->id,
            'roles' => [],
            'created_by_id' => (int) UsersModel::DEVELOPER,
        ]);

        Sanctum::actingAs($user->fresh());

        return $user;
    }
}
