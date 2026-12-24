<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Access\Auth\Mail\SignInAlertMail;
use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Users\Users\Services\UsersForceResetPasswordService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The emailed link to set a new password, after "It wasn't me" or an administrator's reset: the account waits for it
 * (the old password no longer signs in), the link says whether it still works without saying whose account it is, sets
 * the password once, and the user signs in with the new one. Without it the user is locked out: Forgot password refuses
 * an account that waits for a new password.
 */
class NewPasswordLinkTest extends TestCase
{
    use WorksInOrganizations;

    private const OLD = 'Old!Passw0rd';

    private const NEW = 'N3w!Passw0rd';

    private function amina(): UsersModel
    {
        $org = $this->makeOrganization('Kilima Retail');

        return $this->makeUserIn($org, 'editor', [], null, [
            'username' => 'amina', 'email' => 'amina@example.com', 'password' => Hash::make(self::OLD), 'status_id' => StatusesModel::ACTIVE,
        ]);
    }

    private function linkQuery(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    /** The token of the sign-in email's "It wasn't me" link, from a sign-in on a trusted device (no second step). */
    private function itWasntMeToken(UsersModel $user): string
    {
        $device = Str::random(64);
        TrustedDeviceModel::query()->create([
            'user_id' => $user->id, 'token_hash' => TrustedDeviceModel::hash($device), 'device_name' => 'Chrome on Android',
            'ip' => '41.59.0.10', 'last_used_at' => now(), 'expires_at' => now()->addDays(30),
        ]);
        $this->postJson('/api/auth/login', ['username' => 'amina', 'password' => self::OLD, 'device_token' => $device])->assertOk()->assertJsonPath('data.next', 'done');
        $url = null;
        Mail::assertSent(SignInAlertMail::class, function (SignInAlertMail $mail) use (&$url) {
            $url = $mail->data['not_me_url'];

            return true;
        });

        return $this->linkQuery($url)['token'];
    }

    /** The link in the email that asks the user to set a new password: what the user opens. */
    private function emailedLink(UsersModel $user): string
    {
        $sent = NotificationsModel::query()->where('recipient_user_id', $user->id)->latest('id')->firstOrFail();

        return $sent->data['reset_url'];
    }

    private function signIn(string $password)
    {
        return $this->postJson('/api/auth/login', ['username' => 'amina', 'password' => $password]);
    }

    public function test_it_wasnt_me_emails_a_link_that_sets_a_new_password_once(): void
    {
        Mail::fake();
        $user = $this->amina();

        $this->postJson('/api/auth/sign-in-alert/act', ['token' => $this->itWasntMeToken($user), 'action' => 'not_me'])->assertOk();
        $this->signIn(self::OLD)->assertStatus(422); // the account waits for a new password

        $link = $this->emailedLink($user);
        $this->assertSame('/new-password', parse_url($link, PHP_URL_PATH), 'the web app has a page at this path');
        $token = $this->linkQuery($link)['token'];

        $this->getJson('/api/auth/new-password/check?token='.$token)->assertOk()
            ->assertExactJson(['status' => true, 'code' => 200, 'message' => 'Success', 'data' => ['state' => 'ready', 'password_min_length' => 8]]);

        $set = fn (string $password) => $this->postJson('/api/auth/new-password', ['token' => $token, 'password' => $password, 'password_confirmation' => $password]);
        $set('weak')->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertSame((int) StatusesModel::PENDING, (int) $user->fresh()->status_id, 'a refused password changes nothing');

        $set(self::NEW)->assertOk();
        $user->refresh();
        $this->assertSame((int) StatusesModel::ACTIVE, (int) $user->status_id);
        $this->assertNotNull($user->password_set_at);
        $this->signIn(self::OLD)->assertStatus(422);
        $this->signIn(self::NEW)->assertOk();

        $this->getJson('/api/auth/new-password/check?token='.$token)->assertJsonPath('data.state', 'used');
        $set('An0ther!Passw0rd')->assertStatus(422)->assertJsonPath('data.state', 'used');
        $this->assertTrue(Hash::check(self::NEW, $user->fresh()->password), 'a used link sets nothing');
    }

    public function test_an_expired_replaced_or_unknown_link_says_so_and_sets_nothing(): void
    {
        $user = $this->amina();
        $link = fn () => $this->linkQuery($this->emailedLink($user))['token'];
        $check = fn (string $token) => $this->getJson('/api/auth/new-password/check?token='.$token)->assertOk()->json('data.state');
        $set = fn (string $token) => $this->postJson('/api/auth/new-password', ['token' => $token, 'password' => self::NEW, 'password_confirmation' => self::NEW]);

        app(UsersForceResetPasswordService::class)->execute(['uuid' => $user->uuid]);
        $first = $link();
        app(UsersForceResetPasswordService::class)->execute(['uuid' => $user->uuid]);
        $second = $link();
        $this->assertSame('invalid', $check($first), 'a newer link replaces the older one');
        $set($first)->assertStatus(422)->assertJsonPath('data.state', 'invalid');

        $this->travel(8)->days();
        $this->assertSame('expired', $check($second));
        $set($second)->assertStatus(422)->assertJsonPath('data.state', 'expired');

        $this->assertSame('invalid', $check('nope'));
        $set('nope')->assertStatus(422)->assertJsonPath('data.state', 'invalid');
        $this->assertSame(0, ForcePasswordResetModel::query()->whereNotNull('consumed_at')->count());
        $this->assertSame((int) StatusesModel::PENDING, (int) $user->fresh()->status_id);
    }
}
