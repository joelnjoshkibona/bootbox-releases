<?php

namespace App\Platform\Http\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * SelectController's `exclude[]` param — added so a self-referential picker
 * (e.g. Locations' "Parent" field) can exclude a record's own descendants
 * server-side, BEFORE pagination, rather than filtering the response
 * client-side after the fact. A client-side filter would leave pagination
 * metadata (total/last_page) reporting the unfiltered count while the
 * rendered list is shorter — this proves the real, paginated count already
 * reflects the exclusion.
 */
class SelectControllerExcludeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function makeLocation(array $overrides = []): LocationsModel
    {
        return LocationsModel::create(array_merge([
            'name' => 'Select Test '.uniqid(),
            'code' => 'ST'.uniqid(),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            // Under the developer's own location: /select/Locations only offers
            // locations the user can access (AccessibleLocationsTest).
            'parent_id' => UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id'),
            'status_id' => StatusesModel::factory()->create()->id,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    public function test_excluded_ids_never_appear_in_results(): void
    {
        $keep = $this->makeLocation();
        $exclude = $this->makeLocation();

        $response = $this->getJson("/api/select/Locations?per_page=100&exclude[]={$exclude->id}");

        $response->assertStatus(200);
        $ids = array_column($response->json('data.data'), 'id');
        $this->assertContains($keep->id, $ids);
        $this->assertNotContains($exclude->id, $ids);
    }

    public function test_pagination_total_reflects_the_exclusion_not_the_raw_count(): void
    {
        $baseline = $this->getJson('/api/select/Locations?per_page=100')->json('data.meta.total');

        $exclude = $this->makeLocation();

        $afterExclude = $this->getJson("/api/select/Locations?per_page=100&exclude[]={$exclude->id}")
            ->json('data.meta.total');

        // The new record pushed the raw total up by 1; excluding it must
        // bring the reported total back down by 1 too — not just hide it
        // from the rendered array while the metadata still counts it.
        $this->assertSame($baseline + 1 - 1, $afterExclude);
    }

    public function test_non_numeric_exclude_values_are_ignored_not_erroring(): void
    {
        $location = $this->makeLocation();

        $response = $this->getJson("/api/select/Locations?per_page=100&exclude[]=not-a-number&exclude[]={$location->id}");

        $response->assertStatus(200);
        $ids = array_column($response->json('data.data'), 'id');
        $this->assertNotContains($location->id, $ids);
    }
}
