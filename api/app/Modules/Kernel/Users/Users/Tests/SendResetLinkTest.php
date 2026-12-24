<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * An administrator sends a user a link to set a new password: the user is signed out and waits for a new password, and
 * the email's link opens the page that sets it. Never on yourself, on a user whose main role is above yours, on one who
 * has not joined or on one with no email; the user's row says whether you may and why not. (While the Owner makes it wait for
 * approval: AnyActionCanWaitTest.)
 */
class SendResetLinkTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private UsersModel $amina;

    private UsersModel $omari;

    private UsersModel $rehema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->amina = $this->makeUserIn($this->org, 'owner', userAttributes: ['name' => 'Amina Juma', 'email' => 'amina@example.com']);
        $this->omari = $this->makeUserIn($this->org, 'admin', userAttributes: ['name' => 'Omari Mwinyi', 'email' => 'omari@example.com']);
        $this->rehema = $this->makeUserIn($this->org, 'editor', userAttributes: ['name' => 'Rehema Mrema', 'email' => 'rehema@example.com']);
    }

    private function as(UsersModel $user): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $this->org);
    }

    private function send(UsersModel $to, ?UsersModel $by = null)
    {
        return $this->postJson("/api/users/{$to->uuid}/force-reset-password", [], $this->as($by ?? $this->omari));
    }

    /** The user's row in Users, as the one who looks sees it. */
    private function row(UsersModel $user, ?UsersModel $by = null): array
    {
        return $this->getJson('/api/users/list?'.http_build_query(['filters' => ['uuid' => ['operator' => 'eq', 'value' => $user->uuid]]]), $this->as($by ?? $this->omari))
            ->assertOk()->json('data.data.0');
    }

    private function emailedLink(UsersModel $user): string
    {
        return NotificationsModel::query()->where('recipient_user_id', $user->id)->latest('id')->firstOrFail()->data['reset_url'];
    }

    public function test_an_admin_sends_a_link_the_user_is_signed_out_and_waits_and_a_newer_link_cancels_the_older(): void
    {
        $this->rehema->createToken('her phone');
        $this->assertTrue($this->row($this->rehema)['reset_link']['can']);

        $this->send($this->rehema)->assertOk()->assertJsonPath('message', 'A link to set a new password was sent to rehema@example.com.');
        $this->assertSame((int) StatusesModel::PENDING, (int) $this->rehema->fresh()->status_id);
        $this->assertSame(0, $this->rehema->tokens()->count(), 'signed out on every device');
        $first = $this->emailedLink($this->rehema);
        $this->assertSame('/new-password', parse_url($first, PHP_URL_PATH), 'the web app has a page at this path');

        $row = $this->row($this->rehema);
        $this->assertNotNull($row['reset_link_sent_at'], 'Users says she waits for a new password');
        $this->assertNotNull($row['reset_link_expires_at']);
        $this->assertSame('off', $row['two_factor'], 'she has joined: not an invitation');
        $this->assertTrue($row['reset_link']['can'], 'the link can be sent again');

        $this->send($this->rehema)->assertOk();
        $second = $this->emailedLink($this->rehema);
        $this->assertNotSame($first, $second);
        $state = fn (string $url) => $this->getJson('/api/auth/new-password/check?'.parse_url($url, PHP_URL_QUERY))->json('data.state');
        $this->assertSame('invalid', $state($first), 'the newer link cancels the older one');
        $this->assertSame('ready', $state($second));
    }

    public function test_a_user_waiting_for_a_new_password_is_not_invited_again(): void
    {
        $this->send($this->rehema)->assertOk();
        $link = $this->emailedLink($this->rehema);

        $this->postJson("/api/users/{$this->rehema->uuid}/resend-invitation", [], $this->as($this->omari))
            ->assertStatus(422)->assertJsonPath('message', 'waiting for a new password: send the reset link again instead');
        $state = $this->getJson('/api/auth/new-password/check?'.parse_url($link, PHP_URL_QUERY))->json('data.state');
        $this->assertSame('ready', $state, 'her reset link still works');
    }

    public function test_it_is_refused_on_yourself_on_a_user_above_you_on_one_who_has_not_joined_and_on_one_with_no_email(): void
    {
        $invited = $this->makeUserIn($this->org, 'viewer', userAttributes: ['name' => 'Upendo Lyimo', 'email' => 'upendo@example.com', 'status_id' => StatusesModel::PENDING]);
        $noEmail = $this->makeUserIn($this->org, 'viewer', userAttributes: ['name' => 'Zawadi Kileo', 'email' => null, 'phone' => '+255700051787']);
        $cases = [
            [$this->omari, $this->omari, 'Change your own password in your account, under Password.'],
            [$this->amina, $this->omari, "Amina's main role, Owner, is above yours."],
            [$invited, $this->omari, 'Upendo has not joined yet. Resend the invitation instead.'],
            [$noEmail, $this->omari, 'Zawadi has no email to send the link to.'],
        ];
        foreach ($cases as [$to, $by, $why]) {
            $this->assertSame(['can' => false, 'reason' => $why], $this->row($to, $by)['reset_link'], 'the page shows why');
            $this->send($to, $by)->assertStatus(422)->assertJsonPath('message', $why);
        }
        $this->assertSame(0, ForcePasswordResetModel::query()->count(), 'no link went out');
        $this->assertSame((int) StatusesModel::ACTIVE, (int) $this->amina->fresh()->status_id);

        // the Owner may send one to an Admin, and an Admin to another Admin
        $this->send($this->omari, $this->amina)->assertOk();
        $other = $this->makeUserIn($this->org, 'admin', userAttributes: ['name' => 'Neema Kimaro', 'email' => 'neema@example.com']);
        $this->send($other, $this->amina)->assertOk();
    }
}
