<?php

namespace App\Platform\Services\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\ListServiceTrait;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * UsersListService::$filterableFields (and $sortableFields) both list
 * `password` -- a Users.list holder could filter with
 * `filters[password][operator]=begins` (implemented as `LIKE 'value%'`)
 * and recover a bcrypt hash prefix by prefix, or sort by it to leak
 * ordering information about the hash. ListServiceTrait now refuses BOTH
 * regardless of what a module's own $filterableFields/$sortableFields say
 * -- the model's own $hidden is the final word, with no per-module edit
 * needed.
 *
 * @see app(ListServiceTrait::class)->applyFilters()
 * @see app(ListServiceTrait::class)->processListQuery()
 */
class ListFiltersIgnoreHiddenColumnsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    public function test_filtering_by_a_hidden_column_does_not_change_the_result_set(): void
    {
        // the list only holds users assigned in the current organization.
        $member = UsersModel::factory()->create();
        UserLocationsModel::create([
            'user_id' => $member->id, 'location_id' => $this->organizationId(), 'role_id' => MainRoles::idFor('viewer'),
            'is_primary' => true, 'roles' => [], 'created_by_id' => UsersModel::SYSTEM,
        ]);

        $baselineTotal = $this->getJson('/api/users/list')->json('data.meta.total');
        $this->assertGreaterThan(0, $baselineTotal);

        $filtered = $this->getJson('/api/users/list?filters[password][operator]=begins&filters[password][value]=no-hash-starts-like-this')
            ->json('data.meta.total');

        $this->assertSame($baselineTotal, $filtered);
    }

    public function test_sorting_by_a_hidden_column_never_reaches_the_sql_order_by(): void
    {
        DB::connection()->enableQueryLog();

        $response = $this->getJson('/api/users/list?params[sort]=password&params[order]=asc');
        $response->assertStatus(200);

        $orderByQueries = array_filter(
            DB::connection()->getQueryLog(),
            fn (array $entry) => str_contains(strtolower($entry['query']), 'order by')
        );

        $this->assertNotEmpty($orderByQueries, 'Expected at least one logged query with an ORDER BY clause.');
        foreach ($orderByQueries as $entry) {
            $this->assertStringNotContainsStringIgnoringCase('password', $entry['query']);
        }
    }
}
