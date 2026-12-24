<?php

namespace App\Platform\Http\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\SelectController;
use App\Platform\Services\ListServiceTrait;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Feature coverage for four SYSTEM_SHELL runtime fixes found during a live
 * scaffold-and-build session against a new business domain,
 * fixed alongside generator-engine v2.52.0. Each test hits a real HTTP
 * endpoint against a real DB, not a mocked/unit-level shortcut.
 *
 * @see app(ListServiceTrait::class)->applyFilters()
 * @see SelectController::handle()
 * @see \bootstrap\app.php
 */
class RuntimeGotchaFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function makeLocation(array $overrides = []): LocationsModel
    {
        return LocationsModel::create(array_merge([
            'name' => 'Gotcha Test '.uniqid(),
            'code' => 'GT'.uniqid(),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            'parent_id' => $this->organizationId(),
            'status_id' => StatusesModel::factory()->create()->id,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    // ─── app(ListServiceTrait::class)->applyFilters() -- flat {field: value} shape (#22) ──
    //
    // Bug: applyFilters() only recognized the operator-object shape
    // ({field: {operator, value}}) -- a flat {field: value} silently matched
    // neither `isset($criteria['operator'])` nor `array_key_exists('value', ...)`
    // and was skipped entirely with no error, so the list came back fully
    // unfiltered instead of filtered or rejected.

    public function test_flat_filter_shape_actually_filters_not_silently_ignored(): void
    {
        $typeA = LocationTypesModel::factory()->create();
        $typeB = LocationTypesModel::factory()->create();

        $matching = $this->makeLocation(['location_type_id' => $typeA->id]);
        $other = $this->makeLocation(['location_type_id' => $typeB->id]);

        $response = $this->getJson('/api/locations/list?per_page=100&filters[location_type_id]='.$typeA->id);

        $response->assertStatus(200);
        $ids = array_column($response->json('data.data'), 'id');
        $this->assertContains($matching->id, $ids);
        $this->assertNotContains($other->id, $ids, 'a flat filter shape must not silently return every row unfiltered');
    }

    public function test_operator_object_filter_shape_still_works_unchanged(): void
    {
        // Regression guard: the pre-existing, documented shape must keep working.
        $typeA = LocationTypesModel::factory()->create();
        $typeB = LocationTypesModel::factory()->create();

        $matching = $this->makeLocation(['location_type_id' => $typeA->id]);
        $other = $this->makeLocation(['location_type_id' => $typeB->id]);

        $query = http_build_query([
            'per_page' => 100,
            'filters' => ['location_type_id' => ['operator' => 'eq', 'value' => $typeA->id]],
        ]);
        $response = $this->getJson('/api/locations/list?'.$query);

        $response->assertStatus(200);
        $ids = array_column($response->json('data.data'), 'id');
        $this->assertContains($matching->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_a_date_filter_takes_the_whole_day(): void
    {
        // a date field sends 2026-08-05 and the column holds a time: without the whole day, rows go missing or slip in
        $type = LocationTypesModel::factory()->create();
        foreach (['before' => '2026-08-04 23:59:59', 'morning' => '2026-08-05 00:00:00', 'night' => '2026-08-05 23:59:59', 'after' => '2026-08-06 00:00:00'] as $name => $at) {
            $this->makeLocation(['name' => $name, 'location_type_id' => $type->id])->forceFill(['created_at' => $at])->saveQuietly();
        }
        $expected = [
            'eq' => ['morning', 'night'],
            'neq' => ['after', 'before'],
            'gt' => ['after'],
            'gte' => ['after', 'morning', 'night'],
            'lt' => ['before'],
            'lte' => ['before', 'morning', 'night'],
            'between' => ['morning', 'night'],
        ];
        $found = [];
        foreach (array_keys($expected) as $operator) {
            $filters = ['location_type_id' => $type->id, 'created_at' => ['operator' => $operator, 'value' => $operator === 'between' ? ['2026-08-05', '2026-08-05'] : '2026-08-05']];
            $found[$operator] = collect($this->getJson('/api/locations/list?'.http_build_query(['per_page' => 100, 'filters' => $filters]))->assertOk()->json('data.data'))->pluck('name')->sort()->values()->all();
        }
        $this->assertSame($expected, $found);
    }

    // ─── SelectController -- ?filter[] applies even with a format{Module}() override (#29) ──
    //
    // Bug: the `if (!empty($filter))` block that turns ?filter[field]=csv
    // into a whereIn() clause only ran inside the DEFAULT-query branch --
    // any module with a custom format{Module}() override (e.g. Wards ->
    // WardsSelect) silently ignored ?filter[] entirely.

    public function test_select_filter_param_applies_even_with_custom_format_override(): void
    {
        $this->needsModule('Wards'); // its rows are the example
        $keepRegion = $this->modelOf('Wards')::create([
            'name' => 'Keep Ward '.uniqid(),
            'code' => 'KW'.uniqid(),
            'district' => 'District A',
            'district_id' => 1,
            'district_code' => 'DA',
            'region_id' => 111,
            'region_code' => 'RA',
            'region' => 'Region A',
            'created_by_id' => UsersModel::DEVELOPER,
        ]);
        $otherRegion = $this->modelOf('Wards')::create([
            'name' => 'Other Ward '.uniqid(),
            'code' => 'OW'.uniqid(),
            'district' => 'District B',
            'district_id' => 2,
            'district_code' => 'DB',
            'region_id' => 222,
            'region_code' => 'RB',
            'region' => 'Region B',
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        // Wards has its own select (Wards/WardsSelect.php) -- this
        // exercises exactly the branch the bug lived in.
        $response = $this->getJson('/api/select/Wards?per_page=100&filter[region_id]='.$keepRegion->region_id);

        $response->assertStatus(200);
        $ids = array_column($response->json('data.data'), 'id');
        $this->assertContains($keepRegion->id, $ids);
        $this->assertNotContains($otherRegion->id, $ids, '?filter[] must apply even when a custom format override is active');
    }

    // ─── bootstrap/app.php -- raw `throw new \Exception($msg, $httpCode)` mapping (#3) ──
    //
    // Bug: nothing mapped a plain \Exception's numeric getCode() to the
    // actual HTTP response status -- it always rendered as a 500 regardless
    // of what code the exception was constructed with. Verified via a
    // dedicated ad-hoc test route (not a permanent app route) so this test
    // targets the global exception-handler wiring in isolation.

    public function test_raw_exception_with_http_code_renders_that_status(): void
    {
        Route::middleware(['auth:sanctum'])->get('/api/__test/raise-404', function () {
            throw new \Exception('Widget not found', 404);
        });

        $response = $this->getJson('/api/__test/raise-404');

        $response->assertStatus(404);
        $this->assertSame('Widget not found', $response->json('message'));
    }

    public function test_raw_exception_with_no_valid_http_code_still_falls_back_to_500(): void
    {
        // code=0 (the default for `new \Exception($msg)`, e.g. every
        // pre-existing `throw new \Exception('X not found.')` in this
        // codebase) is NOT in the 100-599 range -- must keep 500-ing, not
        // be misinterpreted as a real status.
        Route::middleware(['auth:sanctum'])->get('/api/__test/raise-bare', function () {
            throw new \Exception('Something broke');
        });

        $response = $this->getJson('/api/__test/raise-bare');

        $response->assertStatus(500);
    }
}
