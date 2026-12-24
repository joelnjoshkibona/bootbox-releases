<?php

namespace App\Platform\Services\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\ListServiceTrait;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * "C-b VIEW SEAMS" -- scopedQuery(), the row enricher, and listCounts() --
 * exercised against a minimal fixture service rather than a real module, so
 * the seam itself is proven independent of any one module's own overrides.
 * See CONVENTIONS §20.5.
 */
class ListServiceTraitSeamsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function fixtureService(): object
    {
        return new class
        {
            use ListServiceTrait;

            protected static array $filterableFields = ['id', 'is_active', 'location_id'];

            protected static array $sortableFields = ['id'];

            protected static bool $locationScopeIncludesNull = true;

            public function list(array $d, Builder $q, ?callable $e = null)
            {
                return $this->processListQuery($d, $q, true, $e);
            }

            public function exportRaw(array $d, Builder $q, ?callable $e = null)
            {
                return $this->exportData($d, $q, false, 'raw', $e);
            }
        };
    }

    private function fixtureServiceWithHiddenAndDottedFields(): object
    {
        return new class
        {
            use ListServiceTrait;

            protected static array $filterableFields = ['name', 'password', 'status.name'];
        };
    }

    private function fixtureServiceWithDefaultFilter(): object
    {
        return new class
        {
            use ListServiceTrait;

            protected static array $filterableFields = ['id', 'is_active', 'location_id'];

            protected static array $sortableFields = ['id'];

            protected static bool $locationScopeIncludesNull = true;

            protected static array $defaultListFilters = ['is_active' => ['operator' => 'eq', 'value' => 1]];
        };
    }

    private function makeSubscription(array $overrides = []): NotificationSubscriptionsModel
    {
        return NotificationSubscriptionsModel::create(array_merge([
            'notification_action_id' => NotificationActionsModel::factory()->create(['is_subscribable' => true])->id,
            'subscriber_type' => 'user',
            'subscriber_id' => UsersModel::DEVELOPER,
            'location_id' => null,
            'channels' => ['test'],
            'is_active' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    public function test_scoped_query_matches_the_list_total(): void
    {
        $svc = $this->fixtureService();

        $inLocation = $this->makeSubscription(['location_id' => 1]);
        $nullLocation = $this->makeSubscription(['location_id' => null]);
        $outOfLocation = $this->makeSubscription(['location_id' => 999999]);

        $ids = [$inLocation->id, $nullLocation->id, $outOfLocation->id];
        $data = ['filters' => ['id' => ['operator' => 'in', 'value' => $ids]]];

        $scopedCount = $svc->scopedQuery(NotificationSubscriptionsModel::query(), $data)->count();
        $listTotal = $svc->list($data, NotificationSubscriptionsModel::query())['meta']['total'];

        // 999999 is outside DEVELOPER's own locations; the NULL-location row
        // is visible because the fixture declares $locationScopeIncludesNull.
        $this->assertEquals(2, $scopedCount);
        $this->assertEquals(2, $listTotal);
    }

    public function test_enricher_adds_fields_and_leaves_meta_alone(): void
    {
        $svc = $this->fixtureService();
        $this->makeSubscription(['location_id' => 1]);
        $this->makeSubscription(['location_id' => 1]);

        $enrich = fn (array $rows, array $data) => array_map(fn ($r) => $r + ['extra' => 'x'], $rows);

        $plain = $svc->list([], NotificationSubscriptionsModel::query());
        $enriched = $svc->list([], NotificationSubscriptionsModel::query(), $enrich);

        foreach ($enriched['data'] as $row) {
            $this->assertArrayHasKey('extra', $row);
            $this->assertSame('x', $row['extra']);
        }
        $this->assertSame($plain['meta']['total'], $enriched['meta']['total']);
    }

    public function test_enricher_receives_the_request_data(): void
    {
        $svc = $this->fixtureService();
        $this->makeSubscription(['location_id' => 1]);

        $filters = ['is_active' => ['operator' => 'eq', 'value' => 1]];
        $captured = null;
        $enrich = function (array $rows, array $data) use (&$captured) {
            $captured = $data['filters'] ?? null;

            return $rows;
        };

        $svc->list(['filters' => $filters], NotificationSubscriptionsModel::query(), $enrich);

        $this->assertEquals($filters, $captured);
    }

    public function test_enricher_runs_on_the_non_paginated_branch(): void
    {
        $svc = $this->fixtureService();
        $this->makeSubscription(['location_id' => 1]);

        $enrich = fn (array $rows, array $data) => array_map(fn ($r) => $r + ['extra' => 'x'], $rows);

        $result = $svc->list(['params' => ['paginate' => false]], NotificationSubscriptionsModel::query(), $enrich);

        $this->assertNotEmpty($result['data']);
        foreach ($result['data'] as $row) {
            $this->assertArrayHasKey('extra', $row);
        }
    }

    public function test_export_path_enriches_exactly_once(): void
    {
        $svc = $this->fixtureService();
        $this->makeSubscription(['location_id' => 1]);
        $this->makeSubscription(['location_id' => 1]);

        $calls = 0;
        $enrich = function (array $rows, array $data) use (&$calls) {
            $calls++;

            return array_map(fn ($r) => $r + ['extra' => 'x'], $rows);
        };

        $rows = $svc->exportRaw([], NotificationSubscriptionsModel::query(), $enrich);

        $this->assertSame(1, $calls);
        foreach ($rows as $row) {
            $this->assertArrayHasKey('extra', $row);
        }
    }

    public function test_enricher_that_changes_the_row_count_throws(): void
    {
        $svc = $this->fixtureService();
        $this->makeSubscription(['location_id' => 1]);
        $this->makeSubscription(['location_id' => 1]);

        $enrich = fn (array $rows, array $data) => [];

        $this->expectException(\LogicException::class);
        $svc->list([], NotificationSubscriptionsModel::query(), $enrich);
    }

    public function test_countable_fields_exclude_hidden_and_dotted_columns(): void
    {
        $svc = $this->fixtureServiceWithHiddenAndDottedFields();

        $this->assertSame(['name'], $svc->countableFields(UsersModel::query()));
    }

    public function test_list_counts_skip_a_default_filter_on_the_counted_field_only(): void
    {
        $svc = $this->fixtureServiceWithDefaultFilter();

        $active1 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $active2 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $inactive = $this->makeSubscription(['location_id' => 1, 'is_active' => false]);
        $ids = [$active1->id, $active2->id, $inactive->id];
        $data = ['filters' => ['id' => ['operator' => 'in', 'value' => $ids]]];

        $byActive = $svc->listCounts(NotificationSubscriptionsModel::query(), 'is_active', $data)['data'];
        $byLocation = $svc->listCounts(NotificationSubscriptionsModel::query(), 'location_id', $data)['data'];

        $byActiveMap = collect($byActive)->pluck('count', 'value')->all();
        $this->assertEquals(2, $byActiveMap[1]);
        $this->assertEquals(1, $byActiveMap[0]);
        // location_id is NOT the counted field here, so the default filter
        // (is_active eq 1) still applies -- only the 2 active rows count.
        $this->assertEquals([['value' => 1, 'count' => 2]], $byLocation);
    }

    public function test_list_counts_ignore_an_active_filter_on_the_counted_field(): void
    {
        $svc = $this->fixtureServiceWithDefaultFilter();

        $active1 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $active2 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $inactive = $this->makeSubscription(['location_id' => 1, 'is_active' => false]);
        $ids = [$active1->id, $active2->id, $inactive->id];
        $data = ['filters' => [
            'id' => ['operator' => 'in', 'value' => $ids],
            'is_active' => ['operator' => 'eq', 'value' => 1],
        ]];

        $byActive = $svc->listCounts(NotificationSubscriptionsModel::query(), 'is_active', $data)['data'];
        $byActiveMap = collect($byActive)->pluck('count', 'value')->all();

        $this->assertEquals(2, $byActiveMap[1]);
        $this->assertEquals(1, $byActiveMap[0]);
    }
}
