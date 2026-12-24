<?php

namespace App\Platform\Services\Tests;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Services\ListServiceTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** every module list declares its filter fields (with a `search` field), and location filters can include descendants. */
class ListFilterFieldsTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->headers = $this->asMember($this->makeMember($this->org, 'owner'), $this->org);
    }

    public static function lists(): array
    {
        return [['users'], ['roles'], ['locations'], ['media'], ['user-locations']];
    }

    #[DataProvider('lists')]
    public function test_each_list_declares_filter_fields_with_a_leading_search_field(string $path): void
    {
        $response = $this->withHeaders($this->headers)->getJson("/api/{$path}/list")->assertOk();
        $fields = $response->json('data.filterFields');

        $this->assertIsArray($fields);
        $this->assertSame(['key' => 'search', 'label' => 'Search', 'type' => 'text'], $fields[0]);

        foreach ($fields as $field) {
            $this->assertContains($field['type'], ['text', 'number', 'date', 'boolean', 'select', 'select_paginated']);
            $this->assertNotEmpty($field['key']);
            $this->assertNotEmpty($field['label']);
            if ($field['type'] === 'select') {
                $this->assertNotEmpty($field['options']);
                foreach ($field['options'] as $option) {
                    $this->assertSame(['value', 'label'], array_keys($option));
                    $this->assertIsString($option['value']);
                }
            }
            if ($field['type'] === 'select_paginated') {
                $this->assertNotEmpty($field['module']);
            }
        }

        // The existing response keys are untouched.
        // (Roles also sends its KPI tiles.)
        $this->assertSame(['data', 'meta', 'filters', 'params', 'location_filter', 'filterFields', ...($path === 'roles' ? ['kpis'] : [])], array_keys($response->json('data')));
    }

    public function test_location_fields_are_marked_so_the_ui_can_offer_and_below(): void
    {
        $fields = collect($this->withHeaders($this->headers)->getJson('/api/locations/list')->assertOk()->json('data.filterFields'));

        $this->assertSame(['key' => 'parent_id', 'label' => 'Parent', 'type' => 'select_paginated', 'module' => 'Locations', 'below' => true], $fields->firstWhere('key', 'parent_id'));
        // The location type is a short fixed set, so the Locations screen offers it as pills, not an API select.
        $this->assertSame('select', $fields->firstWhere('key', 'location_type_id')['type']);
        $this->assertArrayNotHasKey('below', $fields->firstWhere('key', 'location_type_id'));
    }

    public function test_a_list_service_without_a_search_field_is_rejected(): void
    {
        $service = new class
        {
            use ListServiceTrait;

            public static function filterFields(): array
            {
                return [['key' => 'name', 'label' => 'Name', 'type' => 'text']];
            }
        };

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('search');
        $service->declaredFilterFields();
    }

    public function test_a_list_service_that_declares_nothing_keeps_its_response(): void
    {
        $service = new class
        {
            use ListServiceTrait;
        };

        $this->assertNull($service->declaredFilterFields());
    }

    public function test_the_search_filter_matches_the_modules_search_columns(): void
    {
        $this->makeBranch($this->org, 'Arusha Branch', ['code' => 'ARU']);
        $this->makeBranch($this->org, 'Mwanza Branch', ['code' => 'MWZ']);

        $names = fn (string $term) => collect($this->withHeaders($this->headers)->getJson('/api/locations/list?'.http_build_query(['filters' => ['search' => $term]]))
            ->assertOk()->json('data.data'))->pluck('name')->all();

        $this->assertSame(['Arusha Branch'], $names('arusha'));
        $this->assertSame(['Mwanza Branch'], $names('MWZ'), 'matches the code too');
        $this->assertSame([], $names('nothing like this'));
        $this->assertGreaterThanOrEqual(3, count($names('')), 'an empty search filters nothing');
    }

    public function test_the_search_filter_reaches_through_relations(): void
    {
        $this->makeMember($this->org, 'viewer', [], null, ['name' => 'Neema Kimaro']);

        $rows = $this->withHeaders($this->headers)->getJson('/api/user-locations/list?'.http_build_query(['filters' => ['search' => 'Neema']]))
            ->assertOk()->json('data.data');

        $this->assertCount(1, $rows);
        $this->assertSame('Neema Kimaro', $rows[0]['user']['name']);
    }

    public function test_a_location_filter_with_below_includes_descendants(): void
    {
        $zone = $this->makeBranch($this->org, 'Northern Zone');
        $branch = $this->makeBranch($zone, 'Arusha Branch');
        $outpost = $this->makeBranch($branch, 'Arusha Outpost');
        $this->makeBranch($this->org, 'Southern Zone');

        $names = fn (array $filter) => collect($this->withHeaders($this->headers)->getJson('/api/locations/list?'.http_build_query(['filters' => ['parent_id' => $filter]]))
            ->assertOk()->json('data.data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Arusha Branch'], $names(['operator' => 'in', 'value' => [$zone->id]]));
        $this->assertSame(['Arusha Branch', 'Arusha Outpost'], $names(['operator' => 'in', 'value' => [$zone->id], 'below' => 1]));
        $this->assertSame(['Arusha Outpost'], $names(['operator' => 'in', 'value' => [$branch->id], 'below' => 1]));
        $this->assertSame([], $names(['operator' => 'in', 'value' => [$outpost->id], 'below' => 1]));
    }

    /** The Users list filters by the member's primary location, one of its columns; "below" expands it. */
    public function test_below_works_on_the_users_primary_location_filter(): void
    {
        $zone = $this->makeBranch($this->org, 'Northern Zone');
        $branch = $this->makeBranch($zone, 'Arusha Branch');
        $this->makeMember($this->org, 'viewer', [], $branch, ['name' => 'Amina Juma']);

        $names = fn (array $filter) => collect($this->withHeaders($this->headers)->getJson('/api/users/list?'.http_build_query(['filters' => ['primary_location' => $filter]]))
            ->assertOk()->json('data.data'))->pluck('name')->all();

        $this->assertSame([], $names(['operator' => 'in', 'value' => [$zone->id]]));
        $this->assertSame(['Amina Juma'], $names(['operator' => 'in', 'value' => [$zone->id], 'below' => 1]));
    }
}
