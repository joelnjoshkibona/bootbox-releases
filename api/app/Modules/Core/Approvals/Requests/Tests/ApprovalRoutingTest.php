<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalEngine;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalRoster;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalRouting;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalService;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Who approves a step: roles at the request's location or above, main roles and named users anywhere,
 * never the requester; escalation to owners and admins; short steps and the capacity rule.
 */
class ApprovalRoutingTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $north;

    private LocationsModel $arusha;

    private LocationsModel $mwanza;

    private RolesModel $supervisor;

    private UsersModel $owner;

    private UsersModel $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->north = $this->makeBranch($this->org, 'Northern Zone');
        $this->arusha = $this->makeBranch($this->north, 'Arusha');
        $this->mwanza = $this->makeBranch($this->org, 'Mwanza');
        $this->supervisor = $this->makeCustomRole($this->org, 'Supervisor', ['Requests.list']);
        $this->owner = $this->makeUserIn($this->org, 'owner', [], null, ['name' => 'Amina Juma']);
        $this->admin = $this->makeUserIn($this->org, 'admin', [], null, ['name' => 'Neema Kimaro']);
        CurrentOrganization::instance()->set($this->org);
    }

    private function roster(): ApprovalRoster
    {
        return ApprovalRoster::for($this->org->id);
    }

    private function resolve(array $chips, int $required, ?LocationsModel $at, ?UsersModel $requester, string $combinator = 'or'): array
    {
        return ApprovalRouting::resolve($chips, $combinator, $required, $this->roster(), $at?->id, $requester?->id);
    }

    private function role(RolesModel $role): array
    {
        return ['kind' => 'role', 'id' => $role->uuid, 'label' => $role->name, 'ref' => $role->id];
    }

    private function user(UsersModel $user): array
    {
        return ['kind' => 'user', 'id' => $user->uuid, 'label' => $user->name, 'ref' => $user->id];
    }

    public function test_a_custom_role_counts_only_at_the_requests_location_or_above(): void
    {
        $zone = $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->north, ['name' => 'Baraka Mushi']);
        $here = $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->arusha, ['name' => 'Hamisi Swai']);
        $elsewhere = $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->mwanza, ['name' => 'Upendo Lyimo']);

        $route = $this->resolve([$this->role($this->supervisor)], 1, $this->arusha, null);

        $this->assertSame(['Baraka Mushi', 'Hamisi Swai'], array_column($route['users'], 'name'));
        $this->assertSame(['Supervisor at Northern Zone', 'Supervisor at Arusha'], array_column($route['users'], 'why'));
        $this->assertNotContains($elsewhere->id, array_column($route['users'], 'id'));
        $this->assertFalse($route['escalated']);
        $this->assertSame([$zone->id, $here->id], array_column($route['users'], 'id'));
    }

    public function test_main_roles_and_named_users_apply_across_the_organization(): void
    {
        $editor = $this->makeUserIn($this->org, 'editor', [], $this->mwanza, ['name' => 'Rehema Mrema']);
        $named = $this->makeUserIn($this->org, 'viewer', [], $this->mwanza, ['name' => 'Upendo Lyimo']);

        $route = $this->resolve([ApprovalRouting::mainChip('editor'), $this->user($named)], 1, $this->arusha, null);

        $this->assertSame(['Rehema Mrema', 'Upendo Lyimo'], array_column($route['users'], 'name'));
        $this->assertSame(['Editor (main role)', 'Upendo Lyimo'], array_column($route['users'], 'why'));
        $this->assertSame($editor->id, $route['users'][0]['id']);
    }

    public function test_a_permission_counts_where_the_user_holds_it_at_the_location(): void
    {
        $exporter = $this->makeCustomRole($this->org, 'Exporter', ['Requests.create']);
        $this->makeUserIn($this->org, 'viewer', [$exporter], $this->arusha, ['name' => 'Hamisi Swai']);
        $this->makeUserIn($this->org, 'viewer', [$exporter], $this->mwanza, ['name' => 'Upendo Lyimo']);

        $route = $this->resolve([['kind' => 'perm', 'id' => 'Requests.create', 'label' => 'Anyone with Requests.create', 'ref' => 'Requests.create']], 1, $this->arusha, null);

        // Owner and Admin hold every permission (main roles apply everywhere).
        $this->assertSame(['Amina Juma', 'Hamisi Swai', 'Neema Kimaro'], array_column($route['users'], 'name'));
    }

    public function test_and_needs_every_chip(): void
    {
        $both = $this->makeUserIn($this->org, 'editor', [$this->supervisor], $this->arusha, ['name' => 'Both']);
        $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->arusha, ['name' => 'Only role']);

        $route = $this->resolve([$this->role($this->supervisor), ApprovalRouting::mainChip('editor')], 1, $this->arusha, null, 'and');

        $this->assertSame([$both->id], array_column($route['users'], 'id'));
    }

    public function test_the_requester_is_never_one_of_the_users(): void
    {
        $requester = $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->arusha, ['name' => 'Hamisi Swai']);
        $other = $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->arusha, ['name' => 'Baraka Mushi']);

        $route = $this->resolve([$this->role($this->supervisor)], 1, $this->arusha, $requester);

        $this->assertSame([$other->id], array_column($route['users'], 'id'));
    }

    public function test_nobody_qualifying_escalates_to_owners_and_admins_but_not_the_requester(): void
    {
        $route = $this->resolve([$this->role($this->supervisor)], 1, $this->arusha, null);

        $this->assertTrue($route['escalated']);
        $this->assertFalse($route['short']);
        $this->assertSame(['Amina Juma', 'Neema Kimaro'], array_column($route['users'], 'name'));
        $this->assertSame(['Escalated: Owner', 'Escalated: Admin'], array_column($route['users'], 'why'));

        $asked = $this->resolve([$this->role($this->supervisor)], 1, $this->arusha, $this->admin);
        $this->assertSame(['Amina Juma'], array_column($asked['users'], 'name'));
    }

    public function test_a_short_step_adds_the_owner_and_needs_only_what_users_can_give(): void
    {
        $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->arusha, ['name' => 'Hamisi Swai']);

        $route = $this->resolve([$this->role($this->supervisor)], 3, $this->arusha, null);

        $this->assertTrue($route['short']);
        $this->assertFalse($route['escalated']);
        $this->assertSame(['Hamisi Swai', 'Amina Juma'], array_column($route['users'], 'name'));
        $this->assertSame('Escalated: Owner', $route['users'][1]['why']);
        $this->assertSame(2, $route['need']);
    }

    public function test_invited_users_who_are_not_active_do_not_approve(): void
    {
        $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->arusha, ['name' => 'Invited', 'status_id' => StatusesModel::PENDING]);

        $this->assertTrue($this->resolve([$this->role($this->supervisor)], 1, $this->arusha, null)['escalated']);
    }

    public function test_capacity_needs_one_spare_user_when_a_step_needs_two_or_more(): void
    {
        $chips = [ApprovalRouting::mainChip('owner'), ApprovalRouting::mainChip('admin')];

        $this->assertSame(['n' => 2, 'min' => 3, 'ok' => false], ApprovalRouting::capacity($chips, 'or', 2, $this->roster()));
        $this->assertSame(['n' => 2, 'min' => 1, 'ok' => true], ApprovalRouting::capacity($chips, 'or', 1, $this->roster()));

        // Anywhere in the organization: a supervisor at Mwanza counts for the capacity.
        $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->mwanza);
        $this->assertSame(['n' => 1, 'min' => 1, 'ok' => true], ApprovalRouting::capacity([$this->role($this->supervisor)], 'or', 1, $this->roster()));
    }

    public function test_the_rule_reads_like_the_prototype(): void
    {
        $this->assertSame('Any 1: Owner (main role)', ApprovalRouting::rule([ApprovalRouting::mainChip('owner')], 'or', 1, 'Arusha Branch'));
        $this->assertSame('2 users: Owner (main role) or Admin (main role)', ApprovalRouting::rule([ApprovalRouting::mainChip('owner'), ApprovalRouting::mainChip('admin')], 'or', 2, 'Arusha Branch'));
        $this->assertSame('Any 1: Supervisor at Arusha or above', ApprovalRouting::rule([$this->role($this->supervisor)], 'or', 1, 'Arusha'));
    }

    public function test_an_organizations_own_copy_of_a_main_role_still_counts_as_that_main_role(): void
    {
        $copy = MainRoles::saveSet(RolesModel::withoutGlobalScopes()->find(MainRoles::sharedIdFor('admin')), ['Requests.list'], null);
        $this->assertNotSame(MainRoles::sharedIdFor('admin'), $copy->id);
        $this->assertSame((int) $copy->id, (int) UserLocationsModel::query()->where('user_id', $this->admin->id)->value('role_id'));

        $route = $this->resolve([ApprovalRouting::mainChip('admin')], 1, $this->arusha, null);

        $this->assertSame([$this->admin->id], array_column($route['users'], 'id'));
    }

    public function test_a_delegate_acts_for_an_approver_but_never_for_the_requester(): void
    {
        $approver = $this->makeUserIn($this->org, 'viewer', [$this->supervisor], $this->arusha, ['name' => 'Hamisi Swai']);
        $delegate = $this->makeUserIn($this->org, 'viewer', [], $this->mwanza, ['name' => 'Upendo Lyimo']);
        ApprovalDelegationsModel::query()->create([
            'delegator_user_id' => $approver->id, 'delegate_user_id' => $delegate->id, 'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addDays(2)->toDateString(), 'status' => 'active', 'created_by_id' => $approver->id,
        ]);
        $request = $this->openRequest([$this->supervisor->id], $this->arusha, $this->owner);

        $this->assertSame(['self' => true], ApprovalEngine::actingFor($request, $approver->id, $this->roster()));
        $acting = ApprovalEngine::actingFor($request, $delegate->id, $this->roster());
        $this->assertSame(['self' => false, 'for' => $approver->id], array_intersect_key($acting, ['self' => 0, 'for' => 0]));
        $this->assertNull(ApprovalEngine::actingFor($request, $this->owner->id, $this->roster()));

        // The delegate asks: they cannot approve it for anyone.
        $theirs = $this->openRequest([$this->supervisor->id], $this->arusha, $delegate);
        $this->assertNull(ApprovalEngine::actingFor($theirs, $delegate->id, $this->roster()));
    }

    /** An open request at $at, one step "any 1 of these roles", raised by $requester. */
    private function openRequest(array $roleIds, LocationsModel $at, UsersModel $requester): RequestsModel
    {
        return CurrentOrganization::instance()->run($this->org, function () use ($roleIds, $at, $requester) {
            $type = RequestTypesModel::query()->create([
                'name' => 'Type '.uniqid(), 'code' => 'T'.uniqid(), 'requires_approval' => true, 'status_id' => StatusesModel::ACTIVE, 'created_by_id' => UsersModel::SYSTEM,
            ]);
            RequestTypeStepsModel::query()->create([
                'request_type_id' => $type->id, 'step_no' => 1, 'name' => 'Supervisor', 'approver_role_ids' => $roleIds,
                'approver_combinator' => 'or', 'required_approvals' => 1, 'created_by_id' => UsersModel::SYSTEM,
            ]);

            return app(ApprovalService::class)->submit(null, $type->id, [], null, 'Please', $at->id, ['label' => 'Thing'], $requester->id);
        });
    }
}
