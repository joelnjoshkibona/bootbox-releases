<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\SelectController;
use Blutrixx\GeneratorEngine\Generators\Backend\Services\Delegation\DelegationServiceGenerator;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Plan 039's delegation and picker fixes.
 *
 * Delegation: every parent-record fetch inside a generated delegation
 * service now goes through the same method_exists()-guarded
 * applyRecordScope() seam a native fetch does (DelegationServiceGenerator::
 * buildScopedParentFetch(), unit-proven in
 * DelegationServiceGeneratorTest::test_scoped_parent_fetch_appears_in_every_enabled_operation_including_delete_check()
 * against a location-bearing parent). The live locations→user-locations
 * delegation exercised below has a NON-bearing parent (LocationsModel has no
 * location_id column and does not declare $locationBearing), so the seam is
 * a verified no-op there -- the 404 for a foreign parent still comes from
 * the CHILD (UserLocationsModel) scope 031 already established. This test
 * re-confirms that end-to-end behavior is unchanged after the delegation
 * generator itself changed, not that this specific route exercises the new
 * parent-side scoping (no shipped delegation has a location-bearing parent
 * today).
 *
 * Pickers: /select/{module} (including the id[] force-include path) now
 * goes through the same seam via SelectController::scopeToAccessibleLocations().
 *
 * @see DelegationServiceGenerator::buildScopedParentFetch()
 * @see SelectController::scopeToAccessibleLocations()
 */
class LocationScopeDelegationAndPickersTest extends TestCase
{
    private function devLocationId(): int
    {
        return (int) UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id');
    }

    private function userLocationAt(int $locationId, array $overrides = []): UserLocationsModel
    {
        return UserLocationsModel::create(array_merge([
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => $locationId,
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => ['test'],
            'granted_permissions' => ['Countries.list'],
            'denied_permissions' => ['Countries.view'],
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    public function test_delegation_view_404s_for_a_foreign_parent_and_succeeds_for_the_dev_parent(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $foreignParent = LocationsModel::factory()->root()->create();
        $ulUnderForeign = $this->userLocationAt($foreignParent->id);
        $this->getJson("/api/locations/{$foreignParent->uuid}/user-locations/{$ulUnderForeign->uuid}/view")
            ->assertStatus(404);

        $devParentId = $this->devLocationId();
        $devParent = LocationsModel::find($devParentId);
        $ulUnderDev = $this->userLocationAt($devParentId);
        $this->getJson("/api/locations/{$devParent->uuid}/user-locations/{$ulUnderDev->uuid}/view")
            ->assertStatus(200);
    }

    // ─── Step 5: picker scoping ───────────────────────────────────────────

    public function test_scope_to_accessible_locations_includes_dev_and_excludes_foreign(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $atDev = $this->userLocationAt($this->devLocationId());
        $atForeign = $this->userLocationAt(LocationsModel::factory()->root()->create()->id);

        $method = new \ReflectionMethod(SelectController::class, 'scopeToAccessibleLocations');
        $method->setAccessible(true);

        $uuids = $method->invoke(null, UserLocationsModel::query(), UserLocationsModel::class)->pluck('uuid')->toArray();

        $this->assertContains($atDev->uuid, $uuids);
        $this->assertNotContains($atForeign->uuid, $uuids);
    }

    public function test_scope_to_accessible_locations_is_a_no_op_for_a_non_bearing_model(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $method = new \ReflectionMethod(SelectController::class, 'scopeToAccessibleLocations');
        $method->setAccessible(true);

        // Not LocationsModel: the Locations picker is deliberately scoped by id
        // (see AccessibleLocationsTest).
        $scopedCount = $method->invoke(null, LocationTypesModel::query(), LocationTypesModel::class)->count();
        $unscopedCount = LocationTypesModel::query()->count();

        $this->assertSame($unscopedCount, $scopedCount);
    }
}
