<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\SelectController;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A user assigned at a location can work in it and everything beneath it
 * (LocationContextService::getUserAccessibleLocations(); the permission
 * gate's ancestor walk grants exactly there). The sidebar switcher (GET /profile/locations) and every location
 * picker (/select/Locations) must offer exactly that set — the switcher used
 * to list only the direct user_locations rows, hiding every branch under an
 * ORGANIZATION assignment, while the picker listed every location in the
 * table.
 */
class AccessibleLocationsTest extends TestCase
{
    private LocationsModel $org;

    private LocationsModel $dar;

    private LocationsModel $mwanza;

    private LocationsModel $darShop;

    private LocationsModel $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = LocationsModel::factory()->create(['name' => 'T Org']);
        $this->mwanza = LocationsModel::factory()->create(['name' => 'T Mwanza', 'parent_id' => $this->org->id]);
        $this->dar = LocationsModel::factory()->create(['name' => 'T Dar', 'parent_id' => $this->org->id]);
        $this->darShop = LocationsModel::factory()->create(['name' => 'T Dar Shop', 'parent_id' => $this->dar->id]);
        $this->foreign = LocationsModel::factory()->create(['name' => 'T Foreign']);
    }

    private function userAssignedAt(LocationsModel $location): UsersModel
    {
        $user = UsersModel::factory()->create();
        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => $location->id,
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => [],
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        return $user;
    }

    private function pickerIds(): array
    {
        $method = new \ReflectionMethod(SelectController::class, 'scopeToAccessibleLocations');
        $method->setAccessible(true);

        return $method->invoke(null, LocationsModel::query(), LocationsModel::class)->pluck('id')->sort()->values()->all();
    }

    public function test_switcher_lists_the_assigned_location_and_its_whole_subtree_in_tree_order(): void
    {
        Sanctum::actingAs($this->userAssignedAt($this->org));

        $rows = $this->getJson('/api/profile/locations')->assertOk()->json('data');

        $this->assertSame(
            [['T Org', 0], ['T Dar', 1], ['T Dar Shop', 2], ['T Mwanza', 1]],
            array_map(fn ($row) => [$row['name'], $row['depth']], $rows)
        );
    }

    public function test_switcher_for_a_branch_user_excludes_the_parent_and_sibling_branches(): void
    {
        Sanctum::actingAs($this->userAssignedAt($this->dar));

        $rows = $this->getJson('/api/profile/locations')->assertOk()->json('data');

        $this->assertSame(
            [['T Dar', 0], ['T Dar Shop', 1]],
            array_map(fn ($row) => [$row['name'], $row['depth']], $rows)
        );
    }

    public function test_switcher_is_empty_for_a_user_with_no_assignment(): void
    {
        Sanctum::actingAs(UsersModel::factory()->create());

        $this->getJson('/api/profile/locations')->assertOk()->assertJsonPath('data', []);
    }

    public function test_location_picker_is_scoped_to_the_same_set(): void
    {
        Sanctum::actingAs($this->userAssignedAt($this->dar));
        $this->assertSame([$this->dar->id, $this->darShop->id], $this->pickerIds());

        Sanctum::actingAs($this->userAssignedAt($this->org));
        $ids = $this->pickerIds();
        foreach ([$this->org, $this->dar, $this->mwanza, $this->darShop] as $location) {
            $this->assertContains($location->id, $ids);
        }
        $this->assertNotContains($this->foreign->id, $ids);
    }
}
