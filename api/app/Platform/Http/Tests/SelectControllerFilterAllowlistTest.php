<?php

namespace App\Platform\Http\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\SelectController;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * `/select/{module}` accepted `?filter[column]=` for ANY column on the
 * model, not just the ones the target module's own ListService declares
 * filterable -- an equality probe against a column never meant to be
 * client-filterable, including a hidden one (see
 * ListFiltersIgnoreHiddenColumnsTest for the list-endpoint half of the same
 * gap). An unknown filter key is now a 400, not a silently-ignored no-op:
 * ignoring it would return every row, which reads to the caller as "this
 * filter matched everything" rather than "this filter isn't allowed" (the
 * exact ambiguity `SelectController.php`'s own docblock at the exclude[]
 * fix describes for a different case).
 *
 * @see SelectController::selectFilterableFields()
 */
class SelectControllerFilterAllowlistTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function makeLocation(array $overrides = []): LocationsModel
    {
        return LocationsModel::create(array_merge([
            'name' => 'Select Allowlist Test '.uniqid(),
            'code' => 'SA'.uniqid(),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            // Under the developer's own location: /select/Locations only offers
            // locations the user can access (AccessibleLocationsTest).
            'parent_id' => UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id'),
            'status_id' => StatusesModel::factory()->create()->id,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    public function test_an_allowlisted_filter_column_returns_only_matching_rows(): void
    {
        $statusId = StatusesModel::factory()->create()->id;
        $match = $this->makeLocation(['status_id' => $statusId]);
        $other = $this->makeLocation();

        $response = $this->getJson("/api/select/Locations?per_page=100&filter[status_id]={$statusId}");

        $response->assertStatus(200);
        $ids = array_column($response->json('data.data'), 'id');
        $this->assertContains($match->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_a_non_allowlisted_filter_column_is_refused(): void
    {
        $response = $this->getJson('/api/select/Locations?filter[created_by_id]=1');

        $response->assertStatus(400);
    }

    public function test_an_array_filter_value_does_not_500(): void
    {
        $statusId = StatusesModel::factory()->create()->id;

        $response = $this->getJson("/api/select/Locations?per_page=100&filter[status_id][]={$statusId}");

        $response->assertStatus(200);
    }

    public function test_a_hidden_column_filter_is_refused(): void
    {
        $response = $this->getJson('/api/select/Users?filter[password]=x');

        $response->assertStatus(400);
    }
}
