<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** users are shared across organizations, but list, select and view only reach users assigned in the current one. */
class UsersPerOrganizationTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $orgA;

    private LocationsModel $orgB;

    private LocationsModel $branchA;

    private UsersModel $ownerA;

    private UsersModel $inA;

    private UsersModel $branchOnlyA;

    private UsersModel $onlyInB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = $this->makeOrganization('Org A');
        $this->orgB = $this->makeOrganization('Org B');
        $this->branchA = $this->makeBranch($this->orgA, 'A Branch');
        $this->ownerA = $this->makeMember($this->orgA, 'owner');
        $this->inA = $this->makeMember($this->orgA, 'editor', [], null, ['name' => 'Ann Alpha']);
        $this->branchOnlyA = $this->makeMember($this->orgA, 'viewer', [], $this->branchA, ['name' => 'Bea Branch']);
        $this->onlyInB = $this->makeMember($this->orgB, 'editor', [], null, ['name' => 'Bob Beta']);
    }

    private function fetch(string $url, ?UsersModel $as = null, ?LocationsModel $org = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->asMember($as ?? $this->ownerA, $org ?? $this->orgA))->getJson($url);
    }

    public function test_the_list_only_holds_users_assigned_in_the_current_organization(): void
    {
        $uuids = collect($this->fetch('/api/users/list?params[per_page]=100')->assertOk()->json('data.data'))->pluck('uuid')->all();

        $this->assertEqualsCanonicalizing([$this->ownerA->uuid, $this->inA->uuid, $this->branchOnlyA->uuid], $uuids);
        $this->assertNotContains($this->onlyInB->uuid, $uuids);
    }

    public function test_the_developer_account_is_never_listed(): void
    {
        $ids = collect($this->fetch('/api/users/list?params[per_page]=100')->json('data.data'))->pluck('id')->all();
        $this->assertNotContains((int) UsersModel::DEVELOPER, $ids);

        $selected = collect($this->fetch('/api/select/Users?per_page=100')->assertOk()->json('data.data'))->pluck('id')->all();
        $this->assertNotContains((int) UsersModel::DEVELOPER, $selected);
    }

    public function test_select_only_offers_users_in_the_current_organization(): void
    {
        $ids = collect($this->fetch('/api/select/Users?per_page=100')->assertOk()->json('data.data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->ownerA->id, $this->inA->id, $this->branchOnlyA->id], $ids);

        // An id passed to be included does not pull in a stranger either.
        $included = collect($this->fetch('/api/select/Users?id[]='.$this->onlyInB->id)->json('data.data'))->pluck('id')->all();
        $this->assertNotContains($this->onlyInB->id, $included);

        // The same user is selectable from their own organization.
        $this->assertContains($this->onlyInB->id, collect($this->fetch('/api/select/Users?per_page=100', $this->onlyInB, $this->orgB)->json('data.data'))->pluck('id')->all());
    }

    public function test_view_returns_404_for_a_user_only_in_another_organization(): void
    {
        $this->fetch("/api/users/{$this->onlyInB->uuid}/view")->assertNotFound();
        $this->fetch("/api/users/{$this->inA->uuid}/view")->assertOk()->assertJsonPath('data.uuid', $this->inA->uuid);
        $this->fetch("/api/users/{$this->onlyInB->uuid}/view", $this->onlyInB, $this->orgB)->assertOk();
    }

    public function test_a_branch_member_sees_only_users_inside_their_locations(): void
    {
        $viewer = $this->makeMember($this->orgA, 'owner', [], $this->branchA);
        $uuids = collect($this->fetch('/api/users/list?params[per_page]=100', $viewer)->assertOk()->json('data.data'))->pluck('uuid')->all();

        $this->assertEqualsCanonicalizing([$viewer->uuid, $this->branchOnlyA->uuid], $uuids);
        $this->fetch("/api/users/{$this->inA->uuid}/view", $viewer)->assertNotFound();
    }
}
