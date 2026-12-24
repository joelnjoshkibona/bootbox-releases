<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\Mail\SignInDetailsChangedMail;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\Mail\OtpVerificationMail;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Sms\SmsGateway;
use App\Platform\Support\Sms\SmsResult;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Changing how a user signs in: a new email or phone of their own is confirmed with a code sent to it, a username needs
 * the password, Profile's plain update changes only the name, and every change (theirs or an administrator's) is told
 * to the address they had.
 */
class SignInDetailsTest extends TestCase
{
    use WorksInOrganizations;

    private const PASSWORD = 'Old!Passw0rd';

    /** @var string[] the texts sent, "to: text" */
    private array $texts = [];

    private function signedInUser(): array
    {
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor', [], null, [
            'name' => 'Amina Juma', 'username' => 'amina', 'email' => 'amina@example.com', 'phone' => '+255700054298',
            'password' => Hash::make(self::PASSWORD), 'status_id' => StatusesModel::ACTIVE,
        ]);

        return [$user, $this->asUserIn($user, $org), $org];
    }

    private function fakeTexts(): void
    {
        config(['services.sms.driver' => 'njiwa']);
        $this->texts = [];
        $this->app->instance(SmsGateway::class, new class($this->texts) implements SmsGateway
        {
            public function __construct(private array &$texts) {}

            public function send(string $to, string $text, ?string $reference = null): SmsResult
            {
                $this->texts[] = "{$to}: {$text}";

                return SmsResult::sent('t-'.count($this->texts));
            }
        });
    }

    private function sentCode(string $to): string
    {
        $code = null;
        Mail::assertSent(OtpVerificationMail::class, function (OtpVerificationMail $mail) use ($to, &$code) {
            $code = $mail->data['code'];

            return $mail->hasTo($to);
        });

        return $code;
    }

    public function test_a_new_email_is_saved_only_with_the_code_sent_to_it_and_the_old_one_is_told(): void
    {
        Mail::fake();
        [$user, $headers] = $this->signedInUser();

        $this->postJson('/api/profile/contact', ['field' => 'email', 'value' => 'amina.new@example.com', 'password' => 'wrong'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/api/profile/contact', ['field' => 'email', 'value' => 'Amina.New@example.com', 'password' => self::PASSWORD], $headers)
            ->assertOk()->assertJsonPath('data.sent_to', 'a•••@example.com');
        $this->assertSame('amina@example.com', $user->fresh()->email, 'nothing changes before the code');

        $this->postJson('/api/profile/contact/confirm', ['code' => 'nope'], $headers)->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->postJson('/api/profile/contact/confirm', ['code' => $this->sentCode('amina.new@example.com')], $headers)->assertOk();

        $this->assertSame('amina.new@example.com', $user->fresh()->email);
        Mail::assertQueued(SignInDetailsChangedMail::class, fn (SignInDetailsChangedMail $m) => $m->hasTo('amina@example.com') && $m->data['field'] === 'email' && ! $m->data['by_admin']);
        $this->postJson('/api/profile/contact/confirm', ['code' => '000000'], $headers)->assertStatus(422);
    }

    public function test_five_wrong_codes_end_the_attempt(): void
    {
        Mail::fake();
        [$user, $headers] = $this->signedInUser();
        $this->postJson('/api/profile/contact', ['field' => 'email', 'value' => 'amina.new@example.com', 'password' => self::PASSWORD], $headers)->assertOk();
        $code = $this->sentCode('amina.new@example.com');

        foreach (range(1, 5) as $_) {
            $this->postJson('/api/profile/contact/confirm', ['code' => $code === '000001' ? '000002' : '000001'], $headers)->assertStatus(422);
        }
        $this->postJson('/api/profile/contact/confirm', ['code' => $code], $headers)->assertStatus(422);
        $this->assertSame('amina@example.com', $user->fresh()->email);
    }

    public function test_an_address_another_account_uses_is_refused(): void
    {
        Mail::fake();
        [, $headers] = $this->signedInUser();
        UsersModel::factory()->create(['email' => 'omari@example.com']);

        $this->postJson('/api/profile/contact', ['field' => 'email', 'value' => 'omari@example.com', 'password' => self::PASSWORD], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['value']);
        $this->postJson('/api/profile/contact', ['field' => 'email', 'value' => 'amina@example.com', 'password' => self::PASSWORD], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['value']);
        Mail::assertNothingSent();
    }

    public function test_a_new_phone_is_confirmed_by_text_and_the_old_phone_is_told(): void
    {
        $this->fakeTexts();
        [$user, $headers] = $this->signedInUser();

        $this->postJson('/api/profile/contact', ['field' => 'phone', 'value' => '0700 057 709', 'password' => self::PASSWORD], $headers)->assertOk();
        $this->assertCount(1, $this->texts);
        $this->assertStringStartsWith('+255700057709: ', $this->texts[0]);
        preg_match('/\b(\d{6})\b/', $this->texts[0], $m);

        $this->postJson('/api/profile/contact/confirm', ['code' => $m[1]], $headers)->assertOk();
        $this->assertSame('+255700057709', $user->fresh()->phone);
        $this->assertStringStartsWith('+255700054298: ', $this->texts[1], 'the old phone is told');
    }

    public function test_a_phone_cannot_be_confirmed_where_texts_are_not_set_up(): void
    {
        [, $headers] = $this->signedInUser();

        $this->postJson('/api/profile/contact', ['field' => 'phone', 'value' => '+255700057709', 'password' => self::PASSWORD], $headers)
            ->assertStatus(422)->assertJsonPath('message', 'Text messages are not set up here, so a new phone number cannot be confirmed. Ask an administrator to change it.');
    }

    public function test_a_username_changes_with_the_password_and_the_email_is_told(): void
    {
        Mail::fake();
        [$user, $headers] = $this->signedInUser();
        UsersModel::factory()->create(['username' => 'omari']);

        $this->putJson('/api/profile/username', ['username' => 'amina.j', 'password' => 'wrong'], $headers)->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->putJson('/api/profile/username', ['username' => 'omari', 'password' => self::PASSWORD], $headers)->assertStatus(422)->assertJsonValidationErrors(['username']);
        $this->putJson('/api/profile/username', ['username' => 'amina.j', 'password' => self::PASSWORD], $headers)->assertOk();

        $this->assertSame('amina.j', $user->fresh()->username);
        Mail::assertQueued(SignInDetailsChangedMail::class, fn (SignInDetailsChangedMail $m) => $m->hasTo('amina@example.com') && $m->data['new'] === 'amina.j');
    }

    public function test_the_plain_profile_update_changes_only_the_name(): void
    {
        [$user, $headers] = $this->signedInUser();

        $this->putJson('/api/profile/update', ['name' => 'Amina J.', 'email' => 'taken@example.com', 'username' => 'taken', 'phone' => '+255700000000'], $headers)->assertOk();

        $user->refresh();
        $this->assertSame('Amina J.', $user->name);
        $this->assertSame(['amina@example.com', 'amina', '+255700054298'], [$user->email, $user->username, $user->phone]);
    }

    public function test_an_administrators_change_is_saved_at_once_and_told_to_the_old_address(): void
    {
        Mail::fake();
        $this->fakeTexts();
        [$user, , $org] = $this->signedInUser();
        $owner = $this->makeUserIn($org, 'owner');

        $this->putJson("/api/users/{$user->uuid}/edit", [
            'name' => $user->name, 'username' => 'amina', 'email' => 'amina.work@example.com', 'phone' => '+255700058846', 'status_id' => StatusesModel::ACTIVE,
        ], $this->asUserIn($owner, $org))->assertOk();

        $this->assertSame('amina.work@example.com', $user->fresh()->email);
        Mail::assertQueued(SignInDetailsChangedMail::class, fn (SignInDetailsChangedMail $m) => $m->hasTo('amina@example.com') && $m->data['by_admin']);
        $this->assertSame(['+255700054298'], array_map(fn ($t) => explode(':', $t)[0], $this->texts), 'the old phone is told, the new one gets nothing');
        Mail::assertNotQueued(SignInDetailsChangedMail::class, fn (SignInDetailsChangedMail $m) => $m->data['field'] === 'username');
    }
}
