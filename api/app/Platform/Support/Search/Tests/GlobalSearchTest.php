<?php

namespace App\Platform\Support\Search\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\Search\GlobalSearchService;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** GET /search: each searchable module's own select search, grouped, permission- and organization-scoped. */
class GlobalSearchTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $other;

    private UsersModel $owner;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->other = $this->makeOrganization('Pwani Agro Dealers');
        $this->owner = $this->makeUserIn($this->org, 'owner', [], null, ['name' => 'Amina Juma', 'email' => 'amina@kilima.test']);
        $this->headers = $this->asUserIn($this->owner, $this->org);
    }

    private function search(string $query, ?array $headers = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers ?? $this->headers)->getJson('/api/search?'.$query);
    }

    private function group(array $groups, string $key): ?array
    {
        return collect($groups)->firstWhere('key', $key);
    }

    public function test_it_groups_matches_per_module_in_the_search_group_shape(): void
    {
        $this->makeUserIn($this->org, 'editor', [], null, ['name' => 'Aminata Otieno', 'email' => 'aminata@kilima.test']);
        $this->makeBranch($this->org, 'Arusha Branch', ['code' => 'ARU-01']);
        $this->makeCustomRole($this->org, 'Arusha supervisor', ['Locations.list']);

        $groups = $this->search('q=Amin')->assertOk()->json('data');
        $users = $this->group($groups, 'users');
        $this->assertSame(['key', 'label', 'icon', 'route', 'total', 'items'], array_keys($users));
        $this->assertSame(['Users', 'Users', 'users', 2], [$users['label'], $users['icon'], $users['route'], $users['total']]);
        $this->assertEqualsCanonicalizing(['Amina Juma', 'Aminata Otieno'], array_column($users['items'], 'title'));
        $this->assertSame(['id', 'title', 'sub'], array_keys($users['items'][0]));
        $amina = collect($users['items'])->firstWhere('title', 'Amina Juma');
        $this->assertSame('Owner · amina@kilima.test', $amina['sub']);
        $this->assertSame($this->owner->uuid, $amina['id']);

        $groups = $this->search('q=Arusha')->assertOk()->json('data');
        $this->assertSame(['locations', 'roles'], array_column($groups, 'key'));
        $location = $this->group($groups, 'locations');
        $this->assertSame(['Locations', 'MapPin', 'locations'], [$location['label'], $location['icon'], $location['route']]);
        $this->assertSame('Arusha Branch', $location['items'][0]['title']);
        $this->assertStringEndsWith(' · ARU-01', $location['items'][0]['sub']);
        $role = $this->group($groups, 'roles');
        $this->assertSame('Shield', $role['icon']);
        $this->assertSame('Custom role · 1 permission', $role['items'][0]['sub']);
    }

    public function test_the_groups_name_only_what_the_user_can_search(): void
    {
        $keys = function (array $headers) {
            $this->app['auth']->forgetGuards();

            return array_column($this->withHeaders($headers)->getJson('/api/search/groups')->assertOk()->json('data'), 'key');
        };
        $clerk = $this->makeUserIn($this->org, 'viewer', [], null, ['name' => 'Rehema Mrema', 'email' => 'rehema@kilima.test']);

        $this->assertContains('users', $keys($this->headers));
        $mine = $keys($this->asUserIn($clerk, $this->org));
        $this->assertNotContains('users', $mine);
        $this->assertNotContains('roles', $mine);
    }

    public function test_main_roles_say_so_and_count_their_permissions(): void
    {
        $role = $this->group($this->search('q=Viewer')->assertOk()->json('data'), 'roles');

        $this->assertSame('Viewer', $role['items'][0]['title']);
        $this->assertMatchesRegularExpression('/^Main role · \d+ permissions$/', $role['items'][0]['sub']);
    }

    public function test_requests_are_found_by_number_or_subject_and_titled_with_both(): void
    {
        $this->needsModule('Requests');
        $type = CurrentOrganization::instance()->run($this->org, fn () => $this->modelOf('RequestTypes')::create([
            'code' => 'PUBLISH_FORM', 'name' => 'Publish a form', 'requires_approval' => true, 'status_id' => 1, 'created_by_id' => 1,
        ]));
        CurrentOrganization::instance()->run($this->org, fn () => $this->modelOf('Requests')::create([
            'number' => 'RQ-2026-0014', 'request_type_id' => $type->id, 'requester_id' => $this->owner->id, 'location_id' => $this->org->id,
            'reason' => "Branch Opening Checklist: Arusha\n\nNeeded for the walk-through.", 'status' => 'in_review', 'current_step' => 1, 'created_by_id' => $this->owner->id,
        ]));

        foreach (['RQ-2026-0014', 'Checklist'] as $term) {
            $group = $this->group($this->search('q='.urlencode($term))->assertOk()->json('data'), 'approvals');
            $this->assertSame(['Approvals', 'Stamp', 'approvals', 1], [$group['label'], $group['icon'], $group['route'], $group['total']]);
            $this->assertSame('RQ-2026-0014 · Branch Opening Checklist: Arusha', $group['items'][0]['title']);
        }
    }

    public function test_it_returns_five_items_and_the_full_total(): void
    {
        foreach (range(1, 7) as $i) {
            $this->makeBranch($this->org, "Zone Branch {$i}");
        }

        $group = $this->group($this->search('q='.urlencode('Zone Branch'))->assertOk()->json('data'), 'locations');

        $this->assertSame(7, $group['total']);
        $this->assertCount(5, $group['items']);
    }

    public function test_short_queries_return_nothing_and_groups_without_matches_are_omitted(): void
    {
        $this->search('q=A')->assertOk()->assertJsonPath('data', []);
        $this->search('q=')->assertOk()->assertJsonPath('data', []);
        $this->search('')->assertOk()->assertJsonPath('data', []);
        $this->search('q=zzzzqqq')->assertOk()->assertJsonPath('data', []);
    }

    public function test_module_limits_the_search_to_one_group(): void
    {
        $this->makeBranch($this->org, 'Arusha Branch');
        $this->makeCustomRole($this->org, 'Arusha supervisor', []);

        $groups = $this->search('q=Arusha&module=roles')->assertOk()->json('data');
        $this->assertSame(['roles'], array_column($groups, 'key'));

        $this->assertSame(['locations'], array_column($this->search('q=Arusha&module=locations')->json('data'), 'key'));
        $this->assertSame([], $this->search('q=Arusha&module=users')->json('data'));
    }

    public function test_a_module_the_user_may_not_list_is_left_out(): void
    {
        $this->makeBranch($this->org, 'Amina Depot');
        $viewer = $this->makeUserIn($this->org, 'viewer', [], null, ['name' => 'Amina Viewer']);

        // A Viewer has no Users.list, Locations.list or Roles.list.
        $this->search('q=Amina', $this->asUserIn($viewer, $this->org))->assertOk()->assertJsonPath('data', []);

        // The Editor holds Users.list and Locations.list, but not Roles.list.
        $editor = $this->makeUserIn($this->org, 'editor');
        $keys = array_column($this->search('q=Amina', $this->asUserIn($editor, $this->org))->json('data'), 'key');
        $this->assertEqualsCanonicalizing(['users', 'locations'], $keys);
    }

    public function test_it_is_scoped_to_the_current_organization(): void
    {
        $foreignOwner = $this->makeUserIn($this->other, 'owner', [], null, ['name' => 'Amina Foreign']);
        $this->makeBranch($this->other, 'Arusha Foreign');
        $this->makeCustomRole($this->other, 'Arusha foreign role', []);
        $this->makeBranch($this->org, 'Arusha Branch');

        $groups = $this->search('q=Amina')->assertOk()->json('data');
        $this->assertSame(['Amina Juma'], array_column($this->group($groups, 'users')['items'], 'title'));

        $groups = $this->search('q=Arusha')->json('data');
        $this->assertSame(['Arusha Branch'], array_column($this->group($groups, 'locations')['items'], 'title'));
        $this->assertNull($this->group($groups, 'roles'));

        // And the other way round.
        $theirs = $this->search('q=Amina', $this->asUserIn($foreignOwner, $this->other))->json('data');
        $this->assertSame(['Amina Foreign'], array_column($this->group($theirs, 'users')['items'], 'title'));
    }

    public function test_users_are_limited_to_the_viewers_locations(): void
    {
        $north = $this->makeBranch($this->org, 'Northern Zone');
        $south = $this->makeBranch($this->org, 'Southern Zone');
        $role = $this->makeCustomRole($this->org, 'Zone manager', ['Users.list']);
        $manager = $this->makeUserIn($this->org, 'viewer', [$role], $north, ['name' => 'Neema Manager']);
        $this->makeUserIn($this->org, 'viewer', [], $north, ['name' => 'Neema North']);
        $this->makeUserIn($this->org, 'viewer', [], $south, ['name' => 'Neema South']);

        $items = $this->group($this->search('q=Neema', $this->asUserIn($manager, $this->org))->assertOk()->json('data'), 'users')['items'];

        $this->assertEqualsCanonicalizing(['Neema Manager', 'Neema North'], array_column($items, 'title'));
    }

    public function test_a_viewed_role_searches_only_what_that_role_may_list(): void
    {
        $this->needsModule('ViewAs');
        $this->makeBranch($this->org, 'Amina Depot');
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers)->postJson('/api/view-as/start', ['mode' => 'role', 'main_role' => 'viewer'])->assertCreated();

        $this->search('q=Amina')->assertOk()->assertJsonPath('data', []);
    }

    public function test_it_runs_the_same_select_search_as_the_picker(): void
    {
        $this->makeBranch($this->org, 'Arusha Branch');

        $picker = collect($this->withHeaders($this->headers)->getJson('/api/select/Locations?search=Arusha')->json('data.data'))->pluck('name')->all();
        $this->app['auth']->forgetGuards();
        $search = collect($this->group($this->search('q=Arusha')->json('data'), 'locations')['items'])->pluck('title')->all();

        $this->assertSame($picker, $search);
    }

    public function test_adding_a_module_is_one_search_entry_in_its_manifest(): void
    {
        $this->needsModule('Requests');
        // the platform's own entries: a product's modules (Custom tier) add theirs on top, and this must hold for it too
        $registry = array_filter(app(GlobalSearchService::class)->searchable(), fn (string $module) => ModuleRegistry::all()[$module]['manifest']['tier'] !== 'Custom', ARRAY_FILTER_USE_KEY);

        $this->assertSame(['Users', 'Locations', 'Roles', 'Requests'], array_keys($registry));
        foreach ($registry as $entry) {
            $this->assertArrayHasKey('key', $entry);
            $this->assertArrayHasKey('label', $entry);
            $this->assertArrayHasKey('icon', $entry);
            $this->assertArrayHasKey('route', $entry);
        }
    }

    public function test_it_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/search?q=Amina')->assertUnauthorized();
    }
}
