<?php

namespace App\Platform\Services\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A delete endpoint refuses exactly what its Delete dialog refuses.
 *
 * The generated *DeleteService classes delete without consulting their *DeleteCheckService, so
 * App\Http\Controllers\Controller::callAction() runs the check first: otherwise only the UI would
 * enforce it and a direct API call could delete a record the dialog refuses. Roles stand in for
 * every module here: a system role is refused by RolesDeleteCheckService only.
 */
class DeleteRespectsDeleteCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function role(string $type): RolesModel
    {
        return RolesModel::create([
            'name' => 'Role '.uniqid(),
            'role_type' => $type,
            'status_id' => StatusesModel::factory()->create()->id,
            'permissions' => [],
            'created_by_id' => UsersModel::DEVELOPER,
        ])->fresh();
    }

    public function test_a_record_the_check_refuses_cannot_be_deleted(): void
    {
        $role = $this->role('system');

        $this->deleteJson("/api/roles/{$role->uuid}/delete")
            ->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('data.can_delete', false);

        $this->assertNotSoftDeleted('roles', ['id' => $role->id]);
    }

    public function test_an_unknown_uuid_is_still_not_found_rather_than_refused(): void
    {
        $this->deleteJson('/api/roles/00000000-0000-0000-0000-000000000000/delete')
            ->assertStatus(422)
            ->assertJsonMissingPath('data.can_delete');
    }

    /**
     * The guard pairs delete{X} with deleteCheck{X} by name. A delete route whose action has no
     * such sibling is unguarded; list it here only with the reason it needs no check.
     */
    public function test_every_delete_route_has_a_check_the_guard_can_find(): void
    {
        $exempt = [
            'App\Modules\Kernel\Content\Menus\MenusController@deleteMenus' => 'deleting a menu entry removes its children by design',
        ];

        $unguarded = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('DELETE', $route->methods(), true) || ! str_ends_with($route->uri(), '/delete')) {
                continue;
            }
            $action = ltrim($route->getActionName(), '\\');
            if (! str_contains($action, '@') || isset($exempt[$action])) {
                continue;
            }
            [$controller, $method] = explode('@', $action);
            if (! method_exists($controller, 'deleteCheck'.substr($method, strlen('delete')))) {
                $unguarded[] = "{$route->uri()} -> {$action}";
            }
        }

        $this->assertSame([], $unguarded, 'Delete routes with no deleteCheck sibling (the guard cannot run a check for them)');
    }
}
