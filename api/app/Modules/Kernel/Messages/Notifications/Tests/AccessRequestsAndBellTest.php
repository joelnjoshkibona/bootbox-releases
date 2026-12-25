<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Queue\Jobs\SendNotificationJob;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Request access and the bell (GET /my-notifications). */
class AccessRequestsAndBellTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private UsersModel $owner;

    private UsersModel $admin;

    private UsersModel $editor;

    private UsersModel $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->owner = $this->makeUserIn($this->org, 'owner');
        $this->admin = $this->makeUserIn($this->org, 'admin');
        $this->editor = $this->makeUserIn($this->org, 'editor');
        $this->viewer = $this->makeUserIn($this->org, 'viewer', [], null, ['name' => 'Hamisi Swai']);
    }

    private function as(UsersModel $user, ?LocationsModel $org = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->asUserIn($user, $org ?? $this->org));
    }

    private function inbox(UsersModel $user)
    {
        return NotificationsModel::where('recipient_user_id', $user->id)->where('source_type', 'access_request');
    }

    public function test_it_notifies_every_owner_and_admin_of_the_organization_and_nobody_else(): void
    {
        $response = $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list', 'page' => 'Users'])->assertCreated();

        $this->assertTrue($response->json('data.requested'));
        $this->assertSame(['requested', 'requested_at'], array_keys($response->json('data')));
        $this->assertNotFalse(strtotime($response->json('data.requested_at')));

        foreach ([$this->owner, $this->admin] as $manager) {
            $notification = $this->inbox($manager)->firstOrFail();
            $this->assertSame('inapp', $notification->channel);
            $this->assertSame('Hamisi Swai is asking for access', $notification->subject);
            $this->assertStringContainsString('Hamisi Swai asked for "Can list Users" (Users.list).', $notification->body_text);
            $this->assertStringContainsString('They were on Users.', $notification->body_text);
            $this->assertSame($this->org->id, (int) $notification->location_id);
            $this->assertNull($notification->read_at);
        }
        $this->assertSame(0, $this->inbox($this->editor)->count());
        $this->assertSame(0, $this->inbox($this->viewer)->count());
    }

    public function test_a_repeat_the_same_day_returns_the_earlier_request_and_sends_nothing(): void
    {
        $first = $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertCreated();
        $count = NotificationsModel::where('source_type', 'access_request')->count();

        $second = $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list', 'page' => 'Elsewhere'])->assertOk();

        $this->assertSame($first->json('data.requested_at'), $second->json('data.requested_at'));
        $this->assertTrue($second->json('data.requested'));
        $this->assertSame($count, NotificationsModel::where('source_type', 'access_request')->count());

        // A different permission, or a different user, is a new request.
        $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Roles.list'])->assertCreated();
        $this->as($this->editor)->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertCreated();
        $this->assertSame($count + 4, NotificationsModel::where('source_type', 'access_request')->count());
    }

    public function test_yesterdays_request_does_not_block_todays(): void
    {
        $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertCreated();
        NotificationsModel::where('source_type', 'access_request')->update(['created_at' => now()->subDay()->startOfDay()->subHour()]);

        $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertCreated();

        $this->assertSame(2, $this->inbox($this->owner)->count());
    }

    public function test_the_requester_is_not_told_about_their_own_request_and_no_email_goes_out(): void
    {
        Mail::fake();
        Queue::fake();

        $this->as($this->admin)->postJson('/api/access-requests', ['permission' => 'Menus.list'])->assertCreated();

        $this->assertSame(0, $this->inbox($this->admin)->count());
        $this->assertSame(1, $this->inbox($this->owner)->count());
        Mail::assertNothingSent();
        Queue::assertNotPushed(SendNotificationJob::class);
    }

    public function test_only_owners_and_admins_of_this_organization_are_told(): void
    {
        $other = $this->makeOrganization('Pwani Agro Dealers');
        $foreignOwner = $this->makeUserIn($other, 'owner');

        $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertCreated();

        $this->assertSame(0, $this->inbox($foreignOwner)->count());
        // The same user is a plain viewer here but an owner elsewhere: only their main role in THIS organization counts.
        $crossOwner = $this->makeUserIn($this->org, 'viewer');
        UserLocationsModel::create([
            'user_id' => $crossOwner->id, 'location_id' => $other->id,
            'role_id' => MainRoles::idFor('owner'), 'is_primary' => true, 'roles' => [], 'created_by_id' => 1,
        ]);
        $this->as($this->editor)->postJson('/api/access-requests', ['permission' => 'Roles.list'])->assertCreated();
        $this->assertSame(0, $this->inbox($crossOwner)->count());
    }

    public function test_it_validates_the_permission_and_the_page(): void
    {
        foreach ([
            [],
            ['permission' => ''],
            ['permission' => 'Nothing.here'],
            ['permission' => 'Users.list', 'page' => str_repeat('p', 121)],
        ] as $payload) {
            $this->as($this->viewer)->postJson('/api/access-requests', $payload)->assertStatus(422);
        }
        $this->assertSame(0, NotificationsModel::where('source_type', 'access_request')->count());
    }

    public function test_it_needs_a_user_of_the_organization(): void
    {
        $this->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertUnauthorized();

        $outsider = $this->makeUserIn($this->makeOrganization('Pwani Agro Dealers'), 'owner');
        $this->as($outsider)->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertForbidden();
    }

    public function test_the_bell_lists_my_in_app_notifications_newest_first_with_the_unread_count(): void
    {
        $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list', 'page' => 'Users'])->assertCreated();
        $this->as($this->editor)->postJson('/api/access-requests', ['permission' => 'Roles.list'])->assertCreated();
        // An email delivery of the same user is not in the bell.
        NotificationsModel::create(['recipient_user_id' => $this->owner->id, 'channel' => 'email', 'subject' => 'Mail only', 'status_id' => 1, 'created_by_id' => 1]);

        $response = $this->as($this->owner)->getJson('/api/my-notifications?limit=10')->assertOk();

        $this->assertSame(2, $response->json('unread'));
        $rows = $response->json('data');
        $this->assertCount(2, $rows);
        $this->assertSame(['uuid', 'title', 'body', 'url', 'icon', 'read_at', 'created_at'], array_keys($rows[0]));
        $this->assertSame(['Hamisi Swai is asking for access'], array_slice(array_column($rows, 'title'), 1));
        $this->assertSame('users', $rows[0]['url']);
        $this->assertNull($rows[0]['read_at']);
        $this->assertNotFalse(strtotime($rows[0]['created_at']));
    }

    public function test_the_bell_honors_the_limit_and_reports_read_state(): void
    {
        foreach (['Users.list', 'Roles.list', 'Menus.list'] as $permission) {
            $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => $permission])->assertCreated();
        }
        $first = $this->inbox($this->owner)->orderBy('id')->first();
        $this->as($this->owner)->putJson("/api/notifications/{$first->uuid}/mark-read")->assertOk();

        $response = $this->as($this->owner)->getJson('/api/my-notifications?limit=2')->assertOk();

        $this->assertCount(2, $response->json('data'));
        $this->assertSame(2, $response->json('unread')); // 3 sent, 1 read: the count is not capped by the limit
        $this->as($this->owner)->getJson('/api/my-notifications?limit=0')->assertStatus(422);
        $this->assertNotNull(collect($this->as($this->owner)->getJson('/api/my-notifications?limit=10')->json('data'))->firstWhere('uuid', $first->uuid)['read_at']);
    }

    public function test_the_bell_is_scoped_to_the_current_organization_and_to_me(): void
    {
        $other = $this->makeOrganization('Pwani Agro Dealers');
        $this->as($this->viewer)->postJson('/api/access-requests', ['permission' => 'Users.list'])->assertCreated();

        // The owner of Kilima is also an admin of Pwani; the request was made in Kilima.
        UserLocationsModel::create([
            'user_id' => $this->owner->id, 'location_id' => $other->id,
            'role_id' => MainRoles::idFor('admin'), 'is_primary' => true, 'roles' => [], 'created_by_id' => 1,
        ]);
        $token = $this->owner->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $inKilima = $this->withHeaders($this->asUserIn($this->owner, $this->org, $token))->getJson('/api/my-notifications')->json();
        $this->app['auth']->forgetGuards();
        $inPwani = $this->withHeaders($this->asUserIn($this->owner, $other, $token))->getJson('/api/my-notifications')->json();

        $this->assertCount(1, $inKilima['data']);
        $this->assertSame(1, $inKilima['unread']);
        $this->assertSame([], $inPwani['data']);
        $this->assertSame(0, $inPwani['unread']);

        // Not anyone else's.
        $this->assertSame([], $this->as($this->editor)->getJson('/api/my-notifications')->json('data'));
    }

    public function test_the_bell_leaves_out_what_the_user_may_no_longer_see(): void
    {
        foreach (['Users.view' => 'Asking for access', 'Notifications.view' => 'Import finished', '' => 'Welcome'] as $needs => $subject) {
            NotificationsModel::create(['recipient_user_id' => $this->viewer->id, 'channel' => 'inapp', 'location_id' => $this->org->id, 'subject' => $subject,
                'data' => $needs === '' ? [] : ['needs_permission' => $needs], 'status_id' => 1, 'created_by_id' => 1]);
        }

        $bell = $this->as($this->viewer)->getJson('/api/my-notifications')->assertOk();

        $this->assertEqualsCanonicalizing(['Import finished', 'Welcome'], array_column($bell->json('data'), 'title'), 'a viewer does not see users');
        $this->assertSame(2, $bell->json('unread'));
    }

    public function test_the_bell_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/my-notifications')->assertUnauthorized();
    }
}
