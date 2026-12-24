<?php

namespace App\Modules\Core\Work\Calendar\Tests;

use App\Modules\Core\Work\Calendar\Services\CalendarSources;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Modules\ModuleRegistry;
use LogicException;
use ReflectionProperty;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The calendar through the API. Bootbox's own modules name no dates, so the test puts Locations on the calendar by the day each
 * was made (a module would say so in its module.json); a product's modules add themselves the same way.
 */
class CalendarTest extends TestCase
{
    use WorksInOrganizations;

    private function onCalendar(string $module, array $calendar): void
    {
        $all = ModuleRegistry::all();
        $all[$module]['manifest']['calendar'] = $calendar;
        (new ReflectionProperty(ModuleRegistry::class, 'all'))->setValue(null, $all);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Records made by the test (an organization's main location) are dated now; now is kept outside every range
        // the tests ask for, so the result never depends on the day the suite runs.
        $this->travelTo('2027-03-01 08:00:00');
    }

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $org);
    }

    public function test_records_overlapping_the_range_are_shown_to_whoever_may_list_them_within_their_reach(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $branch = $this->makeBranch($org, 'Arusha Branch');
        $other = $this->makeBranch($org, 'Moshi Branch');
        LocationsModel::withoutGlobalScopes()->whereKey([$branch->id, $other->id])->update(['created_at' => '2026-11-10 09:00:00']);
        $this->onCalendar('Locations', ['start' => 'created_at']);

        $owner = $this->as($this->makeUserIn($org, 'owner'), $org);
        $r = $this->getJson('/api/calendar?start=2026-11-01&end=2026-11-30', $owner)->assertOk();
        $this->assertSame(['module' => 'Locations', 'label' => 'Locations'], array_intersect_key(collect($r->json('data.sources'))->firstWhere('module', 'Locations'), array_flip(['module', 'label']))); // a product's modules may be on it too
        $titles = array_column($r->json('data.items'), 'title');
        $this->assertContains('Arusha Branch', $titles);
        $this->assertContains('Moshi Branch', $titles);
        $item = collect($r->json('data.items'))->firstWhere('title', 'Arusha Branch');
        $this->assertSame(['module' => 'Locations', 'uuid' => $branch->uuid, 'title' => 'Arusha Branch', 'start' => '2026-11-10', 'end' => null], $item);
        $this->assertSame([], collect($this->getJson('/api/calendar?start=2026-12-01&end=2026-12-31', $this->as($this->makeUserIn($org, 'owner'), $org))->json('data.items'))->where('module', 'Locations')->values()->all());

        // an editor working at one branch sees that branch only; a viewer, who may not list locations, sees no source
        $editor = $this->as($this->makeUserIn($org, 'editor', [], $branch), $org);
        $this->assertSame(['Arusha Branch'], collect($this->getJson('/api/calendar?start=2026-11-01&end=2026-11-30', $editor)->json('data.items'))->where('module', 'Locations')->pluck('title')->all());
        $viewer = $this->as($this->makeUserIn($org, 'viewer'), $org);
        $this->assertNotContains('Locations', array_column($this->getJson('/api/calendar?start=2026-11-01&end=2026-11-30', $viewer)->assertOk()->json('data.sources'), 'module'));
    }

    public function test_a_record_with_an_end_is_a_bar_and_overlaps_by_its_end(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $branch = $this->makeBranch($org, 'Arusha Branch');
        LocationsModel::withoutGlobalScopes()->whereKey($branch->id)->update(['created_at' => '2026-10-20 09:00:00', 'updated_at' => '2026-11-05 09:00:00']);
        $this->onCalendar('Locations', ['start' => 'created_at', 'end' => 'updated_at']);

        $items = $this->getJson('/api/calendar?start=2026-11-01&end=2026-11-30', $this->as($this->makeUserIn($org, 'owner'), $org))->assertOk()->json('data.items');
        $this->assertSame(['start' => '2026-10-20', 'end' => '2026-11-05'], array_intersect_key(collect($items)->firstWhere('title', 'Arusha Branch'), array_flip(['start', 'end'])));
    }

    public function test_a_long_range_and_a_column_that_is_not_a_date_are_refused(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->as($this->makeUserIn($org, 'owner'), $org);
        $this->getJson('/api/calendar?start=2026-01-01&end=2026-06-01', $owner)->assertStatus(422);
        $this->getJson('/api/calendar?start=2026-02-01&end=2026-01-01', $owner)->assertStatus(422)->assertJsonValidationErrors('end');

        $this->onCalendar('Locations', ['start' => 'name']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Locations\'s calendar names name, which is not a date or datetime column of locations.');
        app(CalendarSources::class)->all();
    }
}
