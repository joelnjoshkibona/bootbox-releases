<?php

namespace App\Modules\Core\Users\UserInvitations\Tests;

use App\Modules\Core\Users\UserInvitations\Services\UserInvitationsCreateService;
use App\Modules\Core\Users\UserInvitations\UserInvitationsModel;
use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature coverage for the UserInvitations module.
 *
 * This module is NOT a CRUD resource — it has no list/view/edit/delete
 * routes. Its Controller/Routes/api.php exposes a four-step, unauthenticated
 * invitation-acceptance flow instead:
 *
 *   POST /api/invitations/verify       token + identifier -> OTP sent
 *   POST /api/invitations/otp          token + otp code   -> one-time ticket
 *   POST /api/invitations/resend-otp   token              -> new OTP (rate limited)
 *   POST /api/invitations/set-password token + ticket + password -> account activated
 *
 * All four routes sit in the plain "api" middleware group (see
 * ApplicationServiceProvider::registerModules()), not "auth:sanctum" — so
 * these tests intentionally do NOT call Sanctum::actingAs(). Invitation rows
 * themselves are only ever created internally (UserInvitationsCreateService,
 * invoked from UsersCreateService / UsersController::resendInvitation), so
 * fixtures are built directly via UserInvitationsFactory with an explicit
 * known raw token rather than through an HTTP "create" endpoint.
 */
class UserInvitationsFlowTest extends TestCase
{
    public function test_create_service_generates_invitation_and_supersedes_prior_open_ones(): void
    {
        $user = UsersModel::factory()->create();

        $stale = UserInvitationsModel::factory()->create(['user_id' => $user->id]);

        $result = app(UserInvitationsCreateService::class)->execute($user->id);

        $this->assertTrue($result['status']);
        $this->assertDatabaseHas('user_invitations', ['id' => $result['data']['invitation_id']]);

        // The pre-existing unconsumed invitation for this user must be
        // soft-deleted once a new one is generated.
        $this->assertSoftDeleted('user_invitations', ['id' => $stale->id]);
    }

    public function test_verify_with_valid_token_and_email_identifier_sends_otp(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();

        $response = $this->postJson('/api/invitations/verify', [
            'token' => $rawToken,
            'identifier' => $user->email,
        ]);

        $response->assertStatus(200)->assertJson(['status' => true]);

        $this->assertDatabaseHas('otps', [
            'user_id' => $user->id,
            'type' => 'invitation',
        ]);
    }

    public function test_verify_with_username_identifier_also_succeeds(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();

        $response = $this->postJson('/api/invitations/verify', [
            'token' => $rawToken,
            'identifier' => $user->username,
        ]);

        $response->assertStatus(200)->assertJson(['status' => true]);
    }

    public function test_verify_with_unknown_token_returns_error(): void
    {
        $response = $this->postJson('/api/invitations/verify', [
            'token' => 'not-a-real-token',
            'identifier' => 'someone@example.com',
        ]);

        $response->assertStatus(422)->assertJson(['status' => false]);
    }

    public function test_verify_with_expired_invitation_returns_error(): void
    {
        $user = UsersModel::factory()->create();
        $rawToken = Str::random(64);

        UserInvitationsModel::factory()->expired()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $rawToken),
        ]);

        $response = $this->postJson('/api/invitations/verify', [
            'token' => $rawToken,
            'identifier' => $user->email,
        ]);

        $response->assertStatus(422)->assertJson(['status' => false]);
    }

    public function test_verify_with_mismatched_identifier_returns_error(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();

        $response = $this->postJson('/api/invitations/verify', [
            'token' => $rawToken,
            'identifier' => 'nobody@example.com',
        ]);

        $response->assertStatus(422)->assertJson(['status' => false]);

        $this->assertDatabaseMissing('otps', ['user_id' => $user->id]);
    }

    public function test_verify_validates_required_fields(): void
    {
        $response = $this->postJson('/api/invitations/verify', []);

        // only the token is required; the identifier became optional.
        $response->assertStatus(422)->assertJsonValidationErrors(['token'])->assertJsonMissingValidationErrors(['identifier']);
    }

    public function test_verify_without_an_identifier_sends_the_code_to_the_invited_email(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();

        $this->postJson('/api/invitations/verify', ['token' => $rawToken])
            ->assertOk()
            ->assertJsonPath('data.channel', 'email')
            ->assertJsonPath('data.contact', mb_substr($user->email, 0, 1).'•••@'.explode('@', $user->email)[1])
            ->assertJsonMissingPath('data.ticket');

        $this->assertDatabaseHas('otps', ['user_id' => $user->id, 'type' => 'invitation', 'channel' => 'email']);
    }

    public function test_a_phone_invite_without_an_sms_sender_gets_the_ticket_without_a_code(): void
    {
        config(['services.sms.driver' => null]);
        $user = UsersModel::factory()->create(['email' => null, 'phone' => '+255700046102', 'status_id' => StatusesModel::PENDING]);
        $rawToken = Str::random(64);
        UserInvitationsModel::factory()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', $rawToken)]);

        $ticket = $this->postJson('/api/invitations/verify', ['token' => $rawToken])
            ->assertOk()->assertJsonPath('data.channel', 'none')->json('data.ticket');
        $this->assertSame(0, OTPModel::where('user_id', $user->id)->count());

        $this->postJson('/api/invitations/set-password', [
            'token' => $rawToken, 'ticket' => $ticket, 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd',
        ])->assertOk();
        $this->assertEquals(StatusesModel::ACTIVE, $user->refresh()->status_id);
        $this->postJson('/api/invitations/resend-otp', ['token' => $rawToken])->assertStatus(422);
    }

    public function test_lookup_names_the_organization_and_inviter_and_masks_the_contact(): void
    {
        $inviter = UsersModel::factory()->create(['name' => 'Amina Juma']);
        $organization = Organizations::query()->firstOrFail();
        $user = UsersModel::factory()->create(['email' => 'neema@example.com', 'status_id' => StatusesModel::PENDING]);
        $rawToken = Str::random(64);
        UserInvitationsModel::factory()->create([
            'user_id' => $user->id, 'organization_id' => $organization->id, 'created_by_id' => $inviter->id, 'token_hash' => hash('sha256', $rawToken),
        ]);

        $this->postJson('/api/invitations/lookup', ['token' => $rawToken])->assertOk()->assertExactJson(['data' => [
            'state' => 'valid', 'organization' => $organization->name, 'inviter' => 'Amina Juma', 'name' => $user->name,
            'channel' => 'email', 'contact' => 'n•••@example.com', 'sign_in_as' => 'neema@example.com', 'password_min_length' => 8,
        ]]);
    }

    public function test_lookup_tells_nothing_about_an_unknown_token_and_flags_used_and_expired_links(): void
    {
        $this->postJson('/api/invitations/lookup', ['token' => 'nope'])->assertOk()->assertExactJson(['data' => ['state' => 'invalid']]);

        [, $usedToken, $used] = $this->makeInvitedUser();
        $used->update(['consumed_at' => now()]);
        $this->postJson('/api/invitations/lookup', ['token' => $usedToken])->assertJsonPath('data.state', 'used');

        $user = UsersModel::factory()->create();
        $expiredToken = Str::random(64);
        UserInvitationsModel::factory()->expired()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', $expiredToken)]);
        $this->postJson('/api/invitations/lookup', ['token' => $expiredToken])->assertJsonPath('data.state', 'expired');

        $this->postJson('/api/invitations/lookup', [])->assertStatus(422)->assertJsonValidationErrors(['token']);
    }

    public function test_otp_with_correct_code_generates_ticket(): void
    {
        [$user, $rawToken, $invitation] = $this->makeInvitedUser();
        $code = $this->triggerAndFetchOtpCode($rawToken, $user);

        $response = $this->postJson('/api/invitations/otp', [
            'token' => $rawToken,
            'otp' => $code,
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonStructure(['data' => ['ticket']]);

        $ticket = $response->json('data.ticket');
        $this->assertIsString($ticket);

        $this->assertDatabaseHas('user_invitations', [
            'id' => $invitation->id,
            'ticket_hash' => hash('sha256', $ticket),
        ]);

        $this->assertDatabaseHas('otps', [
            'user_id' => $user->id,
            'code' => $code,
        ]);
        $this->assertNotNull(OTPModel::where('user_id', $user->id)->where('code', $code)->first()->used_at);
    }

    public function test_otp_with_wrong_code_returns_error(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();
        $correctCode = $this->triggerAndFetchOtpCode($rawToken, $user);
        $wrongCode = $correctCode === '000001' ? '000002' : '000001';

        $response = $this->postJson('/api/invitations/otp', [
            'token' => $rawToken,
            'otp' => $wrongCode,
        ]);

        $response->assertStatus(422)->assertJson(['status' => false]);
    }

    public function test_otp_validates_format(): void
    {
        $response = $this->postJson('/api/invitations/otp', [
            'token' => 'whatever',
            'otp' => 'abcdef',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['otp']);
    }

    public function test_resend_otp_immediately_after_verify_is_rate_limited(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();
        $this->triggerAndFetchOtpCode($rawToken, $user);

        $response = $this->postJson('/api/invitations/resend-otp', [
            'token' => $rawToken,
        ]);

        $response->assertStatus(429)->assertJson(['status' => false]);
    }

    public function test_resend_otp_creates_new_code_when_no_recent_otp_exists(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();

        $this->assertSame(0, OTPModel::where('user_id', $user->id)->count());

        $response = $this->postJson('/api/invitations/resend-otp', [
            'token' => $rawToken,
        ]);

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertSame(1, OTPModel::where('user_id', $user->id)->where('type', 'invitation')->count());
    }

    public function test_resend_otp_succeeds_again_once_cooldown_has_passed(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();

        OTPModel::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'code' => '123456',
            'type' => 'invitation',
            'channel' => 'email',
            'expires_at' => now()->addMinutes(5),
            'created_at' => now()->subMinutes(2),
            'updated_at' => now()->subMinutes(2),
        ]);

        $response = $this->postJson('/api/invitations/resend-otp', [
            'token' => $rawToken,
        ]);

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertSame(2, OTPModel::where('user_id', $user->id)->where('type', 'invitation')->count());
    }

    public function test_resend_otp_with_unknown_token_returns_error(): void
    {
        $response = $this->postJson('/api/invitations/resend-otp', [
            'token' => 'bogus-token',
        ]);

        $response->assertStatus(422)->assertJson(['status' => false]);
    }

    public function test_set_password_completes_the_full_invitation_flow(): void
    {
        [$user, $rawToken, $invitation] = $this->makeInvitedUser();
        $code = $this->triggerAndFetchOtpCode($rawToken, $user);

        $otpResponse = $this->postJson('/api/invitations/otp', [
            'token' => $rawToken,
            'otp' => $code,
        ]);
        $ticket = $otpResponse->json('data.ticket');

        $response = $this->postJson('/api/invitations/set-password', [
            'token' => $rawToken,
            'ticket' => $ticket,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(200)->assertJson(['status' => true]);

        $user->refresh();
        $this->assertTrue(Hash::check('Str0ng!Passw0rd', $user->password));
        $this->assertEquals(StatusesModel::ACTIVE, $user->status_id);
        $this->assertNotNull($user->password_set_at);

        $invitation->refresh();
        $this->assertNotNull($invitation->consumed_at);
    }

    public function test_set_password_asks_for_the_minimum_length_in_settings(): void
    {
        SettingsModel::withoutGlobalScopes()->where('key', 'password_min_length')->update(['value' => '14']);
        SettingsModel::bustCache();
        [$user, $rawToken] = $this->makeInvitedUser();
        $code = $this->triggerAndFetchOtpCode($rawToken, $user);
        $ticket = $this->postJson('/api/invitations/otp', ['token' => $rawToken, 'otp' => $code])->json('data.ticket');

        $this->postJson('/api/invitations/lookup', ['token' => $rawToken])->assertJsonPath('data.password_min_length', 14);
        $this->postJson('/api/invitations/set-password', ['token' => $rawToken, 'ticket' => $ticket, 'password' => 'Str0ng!Pass1', 'password_confirmation' => 'Str0ng!Pass1'])
            ->assertStatus(422)->assertJsonValidationErrors(['password']); // 12 characters
        $this->postJson('/api/invitations/set-password', ['token' => $rawToken, 'ticket' => $ticket, 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd'])
            ->assertOk(); // 15 characters
    }

    public function test_set_password_supersedes_other_open_invitations_for_same_user(): void
    {
        [$user, $rawToken, $invitation] = $this->makeInvitedUser();
        $otherOpenInvitation = UserInvitationsModel::factory()->create(['user_id' => $user->id]);

        $code = $this->triggerAndFetchOtpCode($rawToken, $user);
        $ticket = $this->postJson('/api/invitations/otp', [
            'token' => $rawToken,
            'otp' => $code,
        ])->json('data.ticket');

        $this->postJson('/api/invitations/set-password', [
            'token' => $rawToken,
            'ticket' => $ticket,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ])->assertStatus(200);

        $this->assertSoftDeleted('user_invitations', ['id' => $otherOpenInvitation->id]);
    }

    public function test_set_password_with_invalid_ticket_returns_error(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();
        $code = $this->triggerAndFetchOtpCode($rawToken, $user);

        $this->postJson('/api/invitations/otp', [
            'token' => $rawToken,
            'otp' => $code,
        ]);

        $response = $this->postJson('/api/invitations/set-password', [
            'token' => $rawToken,
            'ticket' => 'a-completely-wrong-ticket',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(422)->assertJson(['status' => false]);

        $user->refresh();
        $this->assertNotEquals(StatusesModel::ACTIVE, $user->status_id);
    }

    public function test_set_password_with_expired_ticket_returns_error(): void
    {
        $user = UsersModel::factory()->create();
        $rawToken = Str::random(64);
        $rawTicket = Str::random(64);

        UserInvitationsModel::factory()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $rawToken),
            'ticket_hash' => hash('sha256', $rawTicket),
            'ticket_expires_at' => now()->subMinute(),
        ]);

        $response = $this->postJson('/api/invitations/set-password', [
            'token' => $rawToken,
            'ticket' => $rawTicket,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(422)->assertJson(['status' => false]);
    }

    public function test_set_password_requires_password_confirmation_to_match(): void
    {
        [$user, $rawToken] = $this->makeInvitedUser();
        $code = $this->triggerAndFetchOtpCode($rawToken, $user);
        $ticket = $this->postJson('/api/invitations/otp', [
            'token' => $rawToken,
            'otp' => $code,
        ])->json('data.ticket');

        $response = $this->postJson('/api/invitations/set-password', [
            'token' => $rawToken,
            'ticket' => $ticket,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Different!Passw0rd',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    /**
     * Create a user plus an unconsumed invitation for them with a known raw
     * token (only the sha256 hash is persisted, matching how the real
     * service stores it). Returns [UsersModel, rawToken, UserInvitationsModel].
     */
    private function makeInvitedUser(): array
    {
        $user = UsersModel::factory()->create(['status_id' => StatusesModel::PENDING]);
        $rawToken = Str::random(64);

        $invitation = UserInvitationsModel::factory()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $rawToken),
        ]);

        return [$user, $rawToken, $invitation];
    }

    /**
     * Call /api/invitations/verify to generate a real OTP row (as the
     * application would), then read the code straight out of the database
     * (OTPModel hides "code" from JSON serialization, but the attribute is
     * still readable on the model instance).
     */
    private function triggerAndFetchOtpCode(string $rawToken, UsersModel $user): string
    {
        $this->postJson('/api/invitations/verify', [
            'token' => $rawToken,
            'identifier' => $user->email,
        ])->assertStatus(200);

        $otp = OTPModel::where('user_id', $user->id)
            ->where('type', 'invitation')
            ->latest('created_at')
            ->firstOrFail();

        return $otp->code;
    }
}
