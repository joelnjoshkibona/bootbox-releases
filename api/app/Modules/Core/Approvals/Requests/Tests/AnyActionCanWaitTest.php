<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalActions;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsController;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesDeleteService;
use App\Modules\Kernel\Places\LocationTypes\Services\LocationTypesListService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Services\UsersImportService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ModuleActions;
use App\Platform\Actions\ModuleDeletes;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Services\BaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Any action can wait for approval, with nothing marked in the code: an organization's Owner switches it on, for their
 * organization only. While it is on nobody else gets round it, whichever way they come; once approved the action runs, or
 * the request says why it was not run.
 */
class AnyActionCanWaitTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $branch;

    private UsersModel $amina;

    private UsersModel $omari;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->branch = $this->makeBranch($this->org, 'Arusha Branch');
        $this->amina = $this->makeUserIn($this->org, 'owner', userAttributes: ['name' => 'Amina Juma']);
        $this->omari = $this->makeUserIn($this->org, 'admin', userAttributes: ['name' => 'Omari Mwinyi']);
    }

    private function as(UsersModel $user, ?LocationsModel $org = null): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $org ?? $this->org);
    }

    private function switchOn(string $code, bool $on = true): void
    {
        $this->postJson("/api/request-types/actions/{$code}/active", ['active' => $on], $this->as($this->amina))->assertOk()->assertJsonPath('data.active', $on);
    }

    /** Omari asks for the delete of a location. */
    private function ask(LocationsModel $location): string
    {
        return $this->postJson('/api/approvals/gate/requests', ['action' => 'Locations.delete', 'subject_type' => 'Locations', 'subject_id' => $location->uuid, 'note' => 'Closed since June'], $this->as($this->omari))
            ->assertCreated()->assertJsonPath('data.type.name', 'Delete a location')->json('data.uuid');
    }

    private function approve(string $request, ?UsersModel $by = null): array
    {
        return $this->postJson("/api/requests/{$request}/act", ['decision' => 'approve'], $this->as($by ?? $this->amina))->assertOk()->json('data');
    }

    private function there(LocationsModel $location): bool
    {
        return LocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->whereKey($location->id)->exists();
    }

    public function test_the_owner_switches_it_on_for_their_organization_only(): void
    {
        $this->assertSame(0, RequestTypesModel::withoutGlobalScopes()->where('code', 'Locations.delete')->count(), 'an action starts off');
        $moshi = $this->makeBranch($this->org, 'Moshi Branch');
        $this->deleteJson("/api/locations/{$moshi->uuid}/delete", [], $this->as($this->omari))->assertOk();

        $this->switchOn('Locations.delete');
        $this->getJson("/api/locations/{$this->branch->uuid}/delete/check", $this->as($this->omari))->assertOk()->assertJsonPath('data.approval', true);
        $this->assertSame(['Locations.delete'], $this->getJson('/api/profile', $this->as($this->omari))->assertOk()->json('data.waits_for_approval'));
        $this->deleteJson("/api/locations/{$this->branch->uuid}/delete", [], $this->as($this->omari))->assertStatus(409)->assertJsonPath('data.approval', true);
        $this->assertTrue($this->there($this->branch));

        $other = $this->makeOrganization('Pwani Agro');
        $theirs = $this->makeBranch($other, 'Bagamoyo');
        $this->deleteJson("/api/locations/{$theirs->uuid}/delete", [], $this->as($this->makeUserIn($other, 'admin'), $other))->assertOk();

        // the Owner's own actions run at once, and switched off it runs at once for everyone again
        $dodoma = $this->makeBranch($this->org, 'Dodoma Branch');
        $this->deleteJson("/api/locations/{$dodoma->uuid}/delete", [], $this->as($this->amina))->assertOk();
        $this->switchOn('Locations.delete', false);
        $this->deleteJson("/api/locations/{$this->branch->uuid}/delete", [], $this->as($this->omari))->assertOk();
    }

    public function test_an_approved_delete_runs_and_one_that_no_longer_can_says_why(): void
    {
        $this->switchOn('Locations.delete');
        $moshi = $this->makeBranch($this->org, 'Moshi Branch');
        $first = $this->ask($this->branch);
        $second = $this->ask($moshi);
        $third = $this->ask($last = $this->makeBranch($this->org, 'Shinyanga Branch'));
        $this->assertTrue($this->there($this->branch));

        $done = $this->approve($first);
        $this->assertFalse($this->there($this->branch));
        $this->assertSame(['approved', null, null], [$done['status'], $done['not_run_reason'], $done['subject']['path']]);

        // a store opened under it while the request waited: approved, not run, and the requester is told why
        $this->makeBranch($this->org, 'Moshi Store')->update(['parent_id' => $moshi->id]);
        $late = $this->approve($second);
        $this->assertTrue($this->there($moshi));
        $this->assertSame('approved', $late['status']);
        $this->assertStringContainsString(__(':count location under it. Delete or move them first.', ['count' => 1]), $late['not_run_reason']);
        $this->assertSame("locations/{$moshi->uuid}", $late['subject']['path']);
        $told = NotificationsModel::withoutGlobalScopes()->where('recipient_user_id', $this->omari->id)->where('channel', 'inapp')->latest('id')->firstOrFail();
        $this->assertStringContainsString('was not run', $told->body_text);

        // deleted by the Owner meanwhile
        $this->deleteJson("/api/locations/{$last->uuid}/delete", [], $this->as($this->amina))->assertOk();
        $this->assertSame('The record is already gone.', $this->approve($third)['not_run_reason']);
    }

    public function test_each_user_is_told_in_their_own_language(): void
    {
        $this->omari->update(['language' => 'sw']); // Omari asks in Swahili, Amina decides in English
        $this->switchOn('Locations.delete');
        $request = $this->ask($this->branch);
        $told = fn (UsersModel $u) => NotificationsModel::withoutGlobalScopes()->where('recipient_user_id', $u->id)->where('channel', 'inapp')->latest('id')->firstOrFail()->subject;
        $this->assertStringStartsWith('Approval needed: ', $told($this->amina));

        $this->deleteJson("/api/locations/{$this->branch->uuid}/delete", [], $this->as($this->amina))->assertOk();
        $done = $this->approve($request);
        $this->assertStringStartsWith('Imeidhinishwa, lakini haikutekelezwa: ', $told($this->omari));
        $this->assertSame('Rekodi tayari haipo.', $done['not_run_reason'], 'kept on the request in the words of the user who asked');

        $this->postJson("/api/requests/{$request}/act", ['decision' => 'approve'], $this->as($this->omari) + ['Accept-Language' => 'sw'])
            ->assertJsonPath('message', 'Ombi hili halisubiri uamuzi.');
    }

    public function test_a_delete_that_is_blocked_cannot_be_asked_for(): void
    {
        $this->switchOn('Locations.delete');
        $this->makeBranch($this->org, 'Arusha Store')->update(['parent_id' => $this->branch->id]);

        $this->postJson('/api/approvals/gate/requests', ['action' => 'Locations.delete', 'subject_type' => 'Locations', 'subject_id' => $this->branch->uuid], $this->as($this->omari))->assertStatus(422);
        $this->assertSame(0, RequestsModel::withoutGlobalScopes()->count());
    }

    /** The user's assignment at a location of the organization. */
    private function at(UsersModel $user, LocationsModel $location): UserLocationsModel
    {
        return UserLocationsModel::withoutGlobalScopes()->where('user_id', $user->id)->where('location_id', $location->id)->firstOrFail();
    }

    private function assign(UsersModel $user, LocationsModel $location): UserLocationsModel
    {
        return UserLocationsModel::factory()->create(['user_id' => $user->id, 'location_id' => $location->id, 'role_id' => $this->at($user, $this->org)->role_id, 'is_primary' => false]);
    }

    public function test_removing_a_user_from_a_location_waits_whichever_route_it_comes_by(): void
    {
        $rehema = $this->makeUserIn($this->org, 'viewer', userAttributes: ['name' => 'Rehema Mrema']);
        $row = $this->assign($rehema, $this->branch);
        $this->switchOn('Users.removeFromLocation');
        Route::middleware(['api', 'auth:sanctum', 'apikey', 'permission:Users.manageRoles'])->delete('api/key-probe/user-locations/{uuid}', [LocationsController::class, 'removeAssignment']);
        $keys = ModuleRegistry::isEnabled('ApiKeys'); // a product may leave API keys out
        $secret = $keys ? $this->postJson('/api/api-keys', ['name' => 'Sync', 'scopes' => ['Users.manageRoles']], $this->as($this->omari))->assertCreated()->json('data.secret') : null;

        $this->deleteJson("/api/user-locations/{$row->uuid}", [], $this->as($this->omari))->assertStatus(409)
            ->assertJsonPath('data', ['approval' => true, 'action' => 'Users.removeFromLocation', 'subject_type' => 'UserLocations', 'subject_id' => $row->uuid]);
        $this->deleteJson("/api/user-locations/{$row->uuid}/delete", [], $this->as($this->omari))->assertStatus(409);
        $this->deleteJson("/api/locations/{$this->branch->uuid}/user-locations/{$row->uuid}/delete", [], $this->as($this->omari))->assertStatus(409);
        $this->postJson("/api/users/{$rehema->uuid}/manage-locations", ['operation' => 'unassign', 'location_id' => $this->branch->id], $this->as($this->omari))->assertStatus(409);
        if ($keys) {
            $this->app['auth']->forgetGuards();
            $this->deleteJson("/api/key-probe/user-locations/{$row->uuid}", [], ['Authorization' => "Bearer {$secret}", 'Accept' => 'application/json'])->assertStatus(409);
        }
        $this->assertNull($row->fresh()->deleted_at);

        $ask = fn (UserLocationsModel $r) => $this->postJson('/api/approvals/gate/requests', ['action' => 'Users.removeFromLocation', 'subject_type' => 'UserLocations', 'subject_id' => $r->uuid], $this->as($this->omari))->assertCreated();
        $request = $ask($row)->assertJsonPath('data.subject.label', 'Rehema Mrema · Arusha Branch')->json('data.uuid');
        $this->assertNull($this->approve($request)['not_run_reason']);
        $this->assertNotNull($row->fresh()->deleted_at);
        $this->assertTrue((bool) $this->at($rehema, $this->org)->is_primary);

        // removed by the Owner at once while it waited; and a user taking themselves off does not wait
        $again = $this->assign($rehema, $this->makeBranch($this->org, 'Moshi Branch'));
        $late = $ask($again)->json('data.uuid');
        $this->deleteJson("/api/user-locations/{$again->uuid}", [], $this->as($this->amina))->assertOk();
        $this->assertSame('The record is already gone.', $this->approve($late)['not_run_reason']);
        $own = $this->assign($this->omari, $this->branch);
        $this->deleteJson("/api/user-locations/{$own->uuid}", [], $this->as($this->omari))->assertOk();
    }

    public function test_removing_a_user_from_the_organization_waits_and_never_takes_the_last_owner(): void
    {
        $rehema = $this->makeUserIn($this->org, 'viewer', userAttributes: ['name' => 'Rehema Mrema']);
        $grace = $this->makeUserIn($this->org, 'admin', userAttributes: ['name' => 'Grace Mollel']);
        $this->switchOn('Users.removeFromOrganization');
        $only = fn (UsersModel $u) => $this->at($u, $this->org)->uuid;

        // taking away their last location takes them out of the organization: the user's own locations route does it, the other two refuse to
        $unassign = fn (UsersModel $u) => $this->postJson("/api/users/{$u->uuid}/manage-locations", ['operation' => 'unassign', 'location_id' => $this->org->id], $this->as($this->omari));
        $unassign($rehema)->assertStatus(409)->assertJsonPath('data.action', 'Users.removeFromOrganization')->assertJsonPath('data.subject_id', $rehema->uuid);
        $this->deleteJson("/api/user-locations/{$only($rehema)}/delete", [], $this->as($this->omari))->assertStatus(422);
        $this->deleteJson("/api/user-locations/{$only($rehema)}", [], $this->as($this->omari))->assertStatus(422);

        $ask = fn (UsersModel $u) => $this->postJson('/api/approvals/gate/requests', ['action' => 'Users.removeFromOrganization', 'subject_type' => 'Users', 'subject_id' => $u->uuid], $this->as($this->omari))->assertCreated()->json('data.uuid');
        $first = $ask($rehema);
        $second = $ask($grace);
        $this->assign($rehema, $this->branch); // given another place meanwhile: leaving the organization is leaving all of it
        $this->assertNull($this->approve($first)['not_run_reason']);
        $this->assertSame(0, UserLocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $rehema->id)->count());
        $this->assertNotNull($rehema->fresh());

        // Amina hands the organization over to Grace while the request about Grace waits: Grace is its only Owner
        $admin = $this->at($this->omari, $this->org)->role_id;
        $this->at($grace, $this->org)->update(['role_id' => $this->at($this->amina, $this->org)->role_id]);
        $this->at($this->amina, $this->org)->update(['role_id' => $admin]);
        $this->assertStringContainsString('only Owner', (string) $this->approve($second, $grace)['not_run_reason']);
        $this->assertNotNull($this->at($grace, $this->org));
        $unassign($grace)->assertStatus(422);
    }

    public function test_a_reset_link_waits_and_the_approval_sends_it_or_says_why_not(): void
    {
        $rehema = $this->makeUserIn($this->org, 'viewer', userAttributes: ['name' => 'Rehema Mrema', 'email' => 'rehema@example.com']);
        $grace = $this->makeUserIn($this->org, 'viewer', userAttributes: ['name' => 'Grace Mollel', 'email' => 'grace@example.com']);
        $this->switchOn('Users.forceResetPassword');
        $pending = fn (UsersModel $u) => (int) $u->fresh()->status_id === (int) StatusesModel::PENDING;
        $link = fn (UsersModel $u) => NotificationsModel::query()->where('recipient_user_id', $u->id)->latest('id')->first()?->data['reset_url'] ?? null;

        $this->postJson("/api/users/{$rehema->uuid}/force-reset-password", [], $this->as($this->omari))
            ->assertStatus(409)->assertJsonPath('data.action', 'Users.forceResetPassword')->assertJsonPath('data.subject_id', $rehema->uuid);
        $this->assertFalse($pending($rehema), 'nothing changes until it is approved');

        $ask = fn (UsersModel $u) => $this->postJson('/api/approvals/gate/requests', ['action' => 'Users.forceResetPassword', 'subject_type' => 'Users', 'subject_id' => $u->uuid], $this->as($this->omari));
        $ask($this->amina)->assertStatus(422); // the Owner is above an Admin: it cannot be asked for
        $first = $ask($rehema)->assertCreated()->json('data.uuid');
        $second = $ask($grace)->assertCreated()->json('data.uuid');
        $this->assertNull($link($rehema));

        $this->assertNull($this->approve($first)['not_run_reason']);
        $this->assertTrue($pending($rehema));
        $this->assertSame('/new-password', parse_url((string) $link($rehema), PHP_URL_PATH));

        // Grace left while the request waited: it says so, and nothing is sent
        UserLocationsModel::withoutGlobalScopes()->where('user_id', $grace->id)->delete();
        $this->assertSame(__('users.resetLink.left'), $this->approve($second)['not_run_reason']);
        $this->assertFalse($pending($grace));
    }

    public function test_a_main_role_waits_with_the_role_that_was_chosen_and_no_other_form_gets_round_it(): void
    {
        $rehema = $this->makeUserIn($this->org, 'viewer', userAttributes: ['name' => 'Rehema Mrema']);
        $this->switchOn('Users.changeMainRole');
        $roleOf = fn () => $this->at($rehema, $this->org)->role_id;
        [$viewer, $editor, $admin] = [$roleOf(), MainRoles::idFor('editor'), MainRoles::idFor('admin')];
        $change = fn (string $role, array $more = [], ?UsersModel $by = null) => $this->putJson("/api/users/{$rehema->uuid}/main-role", ['main_role' => $role] + $more, $this->as($by ?? $this->omari));

        $change('editor')->assertStatus(409)->assertJsonPath('data.action', 'Users.changeMainRole')
            ->assertJsonPath('data.changes', [['label' => 'Main role', 'was' => 'Viewer', 'now' => 'Editor']]);
        $change('viewer')->assertOk(); // the role they have
        $change('owner', ['_approval' => ['note' => '']])->assertForbidden(); // what the rules refuse cannot be asked for
        $this->postJson('/api/approvals/gate/requests', ['action' => 'Users.changeMainRole', 'subject_type' => 'Users', 'subject_id' => $rehema->uuid], $this->as($this->omari))->assertStatus(422);

        // the other forms that carry a role
        $row = $this->at($rehema, $this->org);
        $place = ['user_id' => $rehema->id, 'location_id' => $this->org->id, 'is_primary' => true];
        $this->putJson("/api/user-locations/{$row->uuid}/edit", ['role_id' => $admin] + $place, $this->as($this->omari))->assertStatus(422);
        $this->putJson("/api/user-locations/{$row->uuid}/edit", ['role_id' => $viewer] + $place, $this->as($this->omari))->assertOk();
        $this->postJson('/api/user-locations/create', ['role_id' => $admin, 'location_id' => $this->branch->id] + $place, $this->as($this->omari))->assertStatus(422);
        $this->postJson("/api/users/{$rehema->uuid}/manage-locations", ['operation' => 'assign', 'location_id' => $this->branch->id, 'role_id' => $admin], $this->as($this->omari))->assertStatus(422);
        $this->putJson("/api/users/{$rehema->uuid}/edit", ['name' => 'Rehema Mrema', 'username' => $rehema->username, 'email' => $rehema->email, 'status_id' => $rehema->status_id, 'role_id' => $admin], $this->as($this->omari))->assertStatus(422);
        $this->assertSame($viewer, $roleOf());

        $request = $change('editor', ['_approval' => ['note' => 'Runs the till now']])->assertStatus(202)->json('data.approval_request.uuid');
        $this->assertSame($viewer, $roleOf());
        $this->getJson("/api/requests/{$request}/view", $this->as($this->amina))->assertOk()->assertJsonPath('data.changes.0.now', 'Editor')->assertJsonPath('data.creates', false);
        $this->assertNull($this->approve($request)['not_run_reason']);
        $this->assertSame([$editor, $this->omari->id], [$roleOf(), $this->at($rehema, $this->org)->updated_by_id]);

        // the Owner decided otherwise meanwhile, or the one who asked lost the right
        $late = $change('admin', ['_approval' => ['note' => '']])->assertStatus(202)->json('data.approval_request.uuid');
        $change('viewer', by: $this->amina)->assertOk();
        $this->assertStringContainsString('ask again', (string) $this->approve($late)['not_run_reason']);
        $lost = $change('admin', ['_approval' => ['note' => '']])->assertStatus(202)->json('data.approval_request.uuid');
        $this->putJson("/api/users/{$this->omari->uuid}/main-role", ['main_role' => 'viewer'], $this->as($this->amina))->assertOk();
        $this->assertStringContainsString('may no longer', (string) $this->approve($lost)['not_run_reason']);
        $this->assertSame($viewer, $roleOf());
    }

    public function test_while_a_main_role_waits_nobody_new_starts_as_an_admin(): void
    {
        $invite = fn (string $role, string $email, ?UsersModel $by = null) => $this->postJson('/api/users/invite', ['contact' => $email, 'main_role' => $role, 'locations' => [$this->branch->uuid]], $this->as($by ?? $this->omari));
        $invite('admin', 'one@example.test')->assertSuccessful(); // off: as ever
        $this->switchOn('Users.changeMainRole');

        $this->assertStringContainsString('needs approval', $invite('admin', 'two@example.test')->assertStatus(422)->json('errors.main_role.0'));
        $invite('editor', 'two@example.test')->assertSuccessful();
        $invite('viewer', 'three@example.test')->assertSuccessful();
        $invite('admin', 'four@example.test', $this->amina)->assertSuccessful(); // the Owner decides alone

        // the other ways in: the user form, a file, a first place to work for a user of another organization
        $admin = MainRoles::idFor('admin');
        $this->postJson('/api/users/create', ['name' => 'Neema', 'username' => 'neema', 'email' => 'neema@example.test', 'location_id' => $this->branch->id, 'role_id' => $admin], $this->as($this->omari))->assertStatus(422);
        $guest = UsersModel::factory()->create();
        $this->postJson('/api/user-locations/create', ['user_id' => $guest->id, 'location_id' => $this->branch->id, 'is_primary' => true, 'role_id' => $admin], $this->as($this->omari))->assertStatus(422);
        try {
            app(UsersImportService::class)->execute(['name' => 'Juma', 'email' => 'juma@example.test', 'main_role' => 'admin', 'location_id' => $this->branch->id]);
            $this->fail('A file made an Admin.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('main_role', $e->errors());
        }
        $this->assertSame(0, UsersModel::query()->whereIn('email', ['neema@example.test', 'juma@example.test'])->count());
    }

    public function test_an_api_key_does_not_get_round_it(): void
    {
        $this->needsModule('ApiKeys');
        // a route a product opens to other programs
        Route::middleware(['api', 'auth:sanctum', 'apikey', 'permission:Locations.delete'])->delete('api/key-probe/locations/{uuid}', [LocationsController::class, 'deleteLocations']);
        $this->switchOn('Locations.delete');
        $secret = $this->postJson('/api/api-keys', ['name' => 'Sync', 'scopes' => ['Locations.delete']], $this->as($this->omari))->assertCreated()->json('data.secret');

        $this->app['auth']->forgetGuards();
        $this->deleteJson("/api/key-probe/locations/{$this->branch->uuid}", [], ['Authorization' => "Bearer {$secret}", 'Accept' => 'application/json'])->assertStatus(409)->assertJsonPath('data.approval', true);
        $this->assertTrue($this->there($this->branch));
    }

    public function test_a_batch_that_waits_is_one_request_and_the_platforms_own_work_does_not_wait(): void
    {
        $this->switchOn('LocationTypes.delete');
        [$one, $two, $type] = CurrentOrganization::instance()->run($this->org, fn () => LocationTypesModel::factory()->count(3)->create()->all());
        $bulk = (new ReflectionClass(LocationTypesListService::class))->getProperty('bulkActions');
        $bulk->setValue(null, ['delete']);
        try {
            $batch = fn (array $more = []) => $this->postJson('/api/location-types/bulk-action', ['action' => 'delete', 'ids' => [$one->uuid, $two->uuid]] + $more, $this->as($this->omari));
            $batch()->assertStatus(409)->assertJsonPath('data.rows.count', 2)->assertJsonPath('data.action', 'LocationTypes.delete');
            $request = $batch(['_approval' => ['note' => '']])->assertStatus(202)->json('data.approval_request.uuid');
            $this->assertNotNull($one->fresh());
            $two->delete(); // gone by the time it is approved
            $this->approve($request);
        } finally {
            $bulk->setValue(null, []);
        }
        $view = $this->getJson("/api/requests/{$request}/view", $this->as($this->amina))->assertOk()->json('data');
        $this->assertSame([null, 'completed', 1, null], [$view['not_run_reason'], $view['rows']['outcome']['status'], $view['rows']['outcome']['done'], $view['rows']['run']]);
        $this->assertNull(LocationTypesModel::query()->find($one->id));

        // a schedule or a seeder: nobody is signed in
        $this->app->instance('request', Request::create('/'));
        $this->app['auth']->forgetGuards();
        $this->assertNull(Auth::id());
        $this->assertTrue(CurrentOrganization::instance()->run($this->org, fn () => app(LocationTypesDeleteService::class)->execute([], ['uuid' => $type->uuid]))['status']);
    }

    public function test_what_can_wait_is_every_action_but_those_that_would_lock_an_organization_out(): void
    {
        $codes = array_keys(ApprovalActions::declared());
        foreach (['Locations.delete', 'Roles.delete', 'Users.delete', 'Media.delete', 'Users.removeFromLocation', 'Users.removeFromOrganization', 'Users.changeMainRole', 'Users.forceResetPassword'] as $code) {
            $this->assertContains($code, $codes);
        }
        $this->assertSame([], preg_grep('/^(Request|ApprovalDelegations|Menus|Logs|Queue|Scheduled|ApiKeys|UserLocations)/', $codes));

        foreach (ModuleRegistry::enabled() as $key => $module) {
            foreach (ModuleActions::of($key) + array_intersect_key($module['manifest'], ['delete' => 1, 'create' => 1, 'edit' => 1]) as $action => $entry) {
                if (($entry['approval'] ?? null) === false) {
                    $this->assertNotEmpty($entry['approval_why'] ?? null, "{$key}.{$action} is ruled out without saying why (approval_why).");
                }
            }
        }
        // a delete service that skips the gate would be a way round it
        foreach (array_filter(ModuleDeletes::modules(), fn ($key) => in_array("{$key}.delete", $codes, true)) as $key) {
            $service = new ReflectionClass(ModuleRegistry::enabled()[$key]['namespace']."\\Services\\{$key}DeleteService");
            $this->assertTrue(
                ($service->isSubclassOf(BaseService::class) && $service->getMethod('execute')->class === BaseService::class) || str_contains((string) file_get_contents($service->getFileName()), 'ActionGate::holdsDelete($this, $params'),
                "{$service->getName()} must extend BaseService, or start execute() with ActionGate::holdsDelete().",
            );
        }
    }
}
