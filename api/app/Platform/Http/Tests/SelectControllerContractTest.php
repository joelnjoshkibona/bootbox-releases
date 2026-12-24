<?php

namespace App\Platform\Http\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use Illuminate\Testing\TestResponse;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** ids[] resolves labels (flagging archived, deleted and restricted rows), has_more, the opaque after cursor. */
class SelectControllerContractTest extends TestCase
{
    use WorksInOrganizations;

    private $org;

    private $zone;

    private $otherZone;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->zone = $this->makeBranch($this->org, 'Northern Zone');
        $this->otherZone = $this->makeBranch($this->org, 'Southern Zone');
        // Admin of the northern zone only: the southern zone is outside their locations.
        $this->headers = $this->asMember($this->makeMember($this->org, 'admin', [], $this->zone), $this->org);
    }

    private function select(string $module, array $query = []): TestResponse
    {
        return $this->withHeaders($this->headers)->getJson("/api/select/{$module}?".http_build_query($query));
    }

    public function test_items_carry_a_label_a_sub_line_and_their_uuid(): void
    {
        $item = collect($this->select('Locations', ['search' => 'Northern'])->assertOk()->json('data.data'))->firstWhere('id', $this->zone->id);

        $this->assertSame('Northern Zone', $item['label']);
        $this->assertSame($this->zone->uuid, $item['uuid']);
        $this->assertSame($this->zone->id, $item['id']);
        $this->assertSame($this->zone->code, $item['sub'] ?? null);
    }

    public function test_ids_resolve_by_uuid_or_numeric_id_in_request_order(): void
    {
        $other = $this->makeBranch($this->zone, 'Arusha Branch');

        $selected = $this->select('Locations', ['ids' => [$other->uuid, $this->zone->id]])->assertOk()->json('data.selected');

        $this->assertSame([$other->id, $this->zone->id], array_column($selected, 'id'));
        $this->assertSame(['Arusha Branch', 'Northern Zone'], array_column($selected, 'label'));
        $this->assertArrayNotHasKey('deleted', $selected[0]);
        $this->assertArrayNotHasKey('restricted', $selected[0]);
    }

    public function test_selected_is_empty_without_ids_and_the_legacy_id_param_still_pins_items(): void
    {
        $this->assertSame([], $this->select('Locations')->assertOk()->json('data.selected'));

        $branch = $this->makeBranch($this->zone, 'Arusha Branch');
        $ids = array_column($this->select('Locations', ['id' => [$branch->id], 'per_page' => 1])->assertOk()->json('data.data'), 'id');
        $this->assertContains($branch->id, $ids);
    }

    public function test_a_deleted_row_keeps_its_label_flagged_deleted(): void
    {
        $branch = $this->makeBranch($this->zone, 'Closed Branch');
        $branch->delete();

        $selected = $this->select('Locations', ['ids' => [$branch->uuid]])->assertOk()->json('data.selected');

        $this->assertCount(1, $selected);
        $this->assertSame('Closed Branch', $selected[0]['label']);
        $this->assertTrue($selected[0]['deleted']);
        $this->assertNotContains($branch->id, array_column($this->select('Locations', ['per_page' => 100])->json('data.data'), 'id'), 'a deleted row is not offered');
    }

    public function test_an_inactive_row_is_flagged_archived(): void
    {
        $branch = $this->makeBranch($this->zone, 'Dormant Branch', ['status_id' => StatusesModel::INACTIVE]);

        $selected = $this->select('Locations', ['ids' => [$branch->id]])->assertOk()->json('data.selected');

        $this->assertTrue($selected[0]['archived']);
        $this->assertArrayNotHasKey('deleted', $selected[0]);
    }

    public function test_a_row_outside_the_callers_locations_resolves_flagged_restricted(): void
    {
        $selected = $this->select('Locations', ['ids' => [$this->otherZone->id, $this->zone->id]])->assertOk()->json('data.selected');

        $this->assertSame(['Southern Zone', 'Northern Zone'], array_column($selected, 'label'));
        $this->assertTrue($selected[0]['restricted']);
        $this->assertArrayNotHasKey('restricted', $selected[1]);
        $this->assertNotContains($this->otherZone->id, array_column($this->select('Locations', ['per_page' => 100])->json('data.data'), 'id'), 'and it is still not offered');
    }

    public function test_another_organizations_rows_never_resolve(): void
    {
        $other = $this->makeOrganization('Pwani Agro Dealers');

        $this->assertSame([], $this->select('Locations', ['ids' => [$other->id, $other->uuid]])->assertOk()->json('data.selected'));
    }

    public function test_users_outside_the_organization_never_resolve(): void
    {
        $other = $this->makeOrganization('Pwani Agro Dealers');
        $stranger = $this->makeMember($other, 'viewer', [], null, ['name' => 'Juma Stranger']);
        $colleague = $this->makeMember($this->org, 'viewer', [], $this->zone, ['name' => 'Neema Kimaro']);

        $selected = $this->select('Users', ['ids' => [$stranger->id, $colleague->uuid]])->assertOk()->json('data.selected');

        $this->assertSame(['Neema Kimaro'], array_column($selected, 'label'));
        $this->assertSame($colleague->email, $selected[0]['sub']);
    }

    public function test_page_mode_reports_has_more_and_keeps_the_existing_meta(): void
    {
        foreach (range(1, 4) as $i) {
            $this->makeBranch($this->zone, "Branch {$i}");
        }

        $first = $this->select('Locations', ['per_page' => 2])->assertOk()->json('data.meta');
        $this->assertTrue($first['has_more']);
        $this->assertNull($first['next_cursor']);
        foreach (['current_page', 'from', 'last_page', 'path', 'per_page', 'to', 'total', 'included_ids', 'included_count', 'excluded_count'] as $key) {
            $this->assertArrayHasKey($key, $first);
        }

        $last = $this->select('Locations', ['per_page' => 100])->assertOk()->json('data.meta');
        $this->assertFalse($last['has_more']);
    }

    public function test_the_after_cursor_walks_every_row_once(): void
    {
        foreach (range(1, 5) as $i) {
            $this->makeBranch($this->zone, "Branch {$i}");
        }
        $everything = array_column($this->select('Locations', ['per_page' => 100])->json('data.data'), 'id');
        sort($everything);

        $seen = [];
        $after = '';
        for ($page = 0; $page < 10; $page++) {
            $body = $this->select('Locations', ['per_page' => 2, 'after' => $after])->assertOk()->json('data');
            $seen = array_merge($seen, array_column($body['data'], 'id'));
            $this->assertLessThanOrEqual(2, count($body['data']));
            $this->assertArrayNotHasKey('total', $body['meta'], 'cursor paging does not count');
            if (! $body['meta']['has_more']) {
                $this->assertNull($body['meta']['next_cursor']);
                break;
            }
            $this->assertNotEmpty($body['meta']['next_cursor']);
            $after = $body['meta']['next_cursor'];
        }

        $this->assertSame($everything, $seen);
        $this->assertSame(count($seen), count(array_unique($seen)));
    }

    public function test_a_bad_cursor_is_a_400(): void
    {
        $this->select('Locations', ['after' => 'not-a-cursor!!'])->assertStatus(400);
    }
}
