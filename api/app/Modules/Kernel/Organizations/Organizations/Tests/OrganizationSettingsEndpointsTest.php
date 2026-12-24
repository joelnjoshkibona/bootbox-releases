<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\System\Settings\SettingsModel;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** GET/PATCH /organization/settings and PATCH /organization. */
class OrganizationSettingsEndpointsTest extends TestCase
{
    use WorksInOrganizations;

    private $orgA;

    private $orgB;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orgA = $this->makeOrganization('Kilima Retail');
        $this->orgB = $this->makeOrganization('Pwani Agro Dealers');
        // the Owner has an authenticator app: requiring two-step verification would otherwise stop them at the next request
        $owner = $this->makeMember($this->orgA, 'owner');
        $owner->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['aaaa-bbbb']])->save();
        $this->owner = $this->asMember($owner, $this->orgA);
    }

    private function save(array $body, ?array $headers = null)
    {
        return $this->withHeaders($headers ?? $this->owner)->patchJson('/api/organization/settings', $body);
    }

    public function test_reads_the_defaults_for_a_new_organization(): void
    {
        $data = $this->withHeaders($this->owner)->getJson('/api/organization/settings')->assertOk()->json('data');

        $this->assertSame('Kilima Retail', $data['name']);
        $this->assertSame('Africa/Dar_es_Salaam', $data['timezone']);
        $this->assertSame(['on' => true, 'from' => '20:00', 'to' => '07:00'], $data['quiet_hours']);
        $this->assertSame([], $data['summary_view_defaults']);
        $this->assertSame(120, $data['session_timeout_minutes']);
        $this->assertSame(0, $data['app_lock_minutes']);
        $this->assertSame(['accent', 'logo_media_uuid', 'email_footer_html', 'accent_tokens'], array_keys($data['branding']));
        $this->assertIsInt($data['members_without_2fa']);
    }

    public function test_every_time_zone_the_server_knows_is_offered_with_its_offset_and_the_chosen_ones_short_name(): void
    {
        $data = $this->withHeaders($this->owner)->getJson('/api/organization/settings')->assertOk()->json('data');

        $this->assertCount(count(timezone_identifiers_list()), $data['timezones']);
        $this->assertContains(['value' => 'Africa/Dar_es_Salaam', 'offset' => '+03:00'], $data['timezones']);
        $this->assertContains(['value' => 'Asia/Kolkata', 'offset' => '+05:30'], $data['timezones']);
        $this->assertSame('EAT', $data['timezone_abbr']);

        $this->save(['timezone' => 'Asia/Kolkata'])->assertOk()->assertJsonPath('data.timezone_abbr', 'IST');
    }

    public function test_each_key_saves_alone_into_an_organization_row_and_not_the_app_wide_default(): void
    {
        $this->save(['timezone' => 'UTC'])->assertOk()->assertJsonPath('data.timezone', 'UTC');
        $this->save(['session_timeout_minutes' => 480])->assertOk()->assertJsonPath('data.session_timeout_minutes', 480);
        $this->save(['require_2fa' => true])->assertOk()->assertJsonPath('data.require_2fa', true);
        $this->save(['quiet_hours' => ['on' => false, 'from' => '21:00', 'to' => '06:00']])->assertOk()->assertJsonPath('data.quiet_hours.from', '21:00');
        $this->save(['summary_view_defaults' => ['rating' => 'columns', 'single_choice' => 'bars']])->assertOk()
            ->assertJsonPath('data.summary_view_defaults.rating', 'columns')
            ->assertJsonMissingPath('data.summary_view_defaults.single_choice'); // equal to the built-in default: no override
        $this->save(['branding' => ['accent' => 'violet']])->assertOk()->assertJsonPath('data.branding.accent', 'violet');

        $appWide = SettingsModel::withoutGlobalScopes()->whereNull('organization_id')->where('key', 'timezone')->value('value');
        $this->assertSame('Africa/Dar_es_Salaam', $appWide);
        $this->assertSame('UTC', SettingsModel::withoutGlobalScopes()->where('organization_id', $this->orgA->id)->where('key', 'timezone')->value('value'));
    }

    public function test_another_organization_still_sees_the_defaults(): void
    {
        CurrentOrganization::instance()->run($this->orgA->id, fn () => OrganizationSettings::put('timezone', 'UTC'));
        // Organization B still sees the defaults.
        $b = $this->withHeaders($this->asMember($this->makeMember($this->orgB, 'owner'), $this->orgB))->getJson('/api/organization/settings')->assertOk()->json('data');
        $this->assertSame('Africa/Dar_es_Salaam', $b['timezone']);
        $this->assertSame(120, $b['session_timeout_minutes']);
        $this->assertSame([], $b['summary_view_defaults']);
    }

    public function test_validation_per_key(): void
    {
        $this->save(['timezone' => 'Mars/Olympus'])->assertStatus(422)->assertJsonValidationErrors('timezone');
        $this->save(['session_timeout_minutes' => 45])->assertStatus(422)->assertJsonValidationErrors('session_timeout_minutes');
        $this->save(['quiet_hours' => ['on' => true, 'from' => '20:30', 'to' => '07:00']])->assertStatus(422)->assertJsonValidationErrors('quiet_hours.from');
        $this->save(['summary_view_defaults' => ['rating' => 'donut']])->assertStatus(422);
        $this->save(['summary_view_defaults' => ['essay' => 'bars']])->assertStatus(422);
        $this->save(['timezone' => 'UTC', 'require_2fa' => true])->assertStatus(422); // one key at a time
        $this->save(['app_name' => 'x'])->assertStatus(422);
        $this->save(['branding' => ['email_footer_html' => '<p>'.str_repeat('a', 401).'</p>']])->assertStatus(422)->assertJsonValidationErrors('branding.email_footer_html');
    }

    public function test_the_email_footer_is_sanitized(): void
    {
        $this->save(['branding' => ['email_footer_html' => '<p>Call us</p><script>alert(1)</script>']])->assertOk();
        $footer = $this->withHeaders($this->owner)->getJson('/api/organization/settings')->json('data.branding.email_footer_html');

        $this->assertStringContainsString('Call us', $footer);
        $this->assertStringNotContainsString('script', $footer);
    }

    public function test_the_logo_must_be_an_image_of_this_organization(): void
    {
        $make = fn ($org, string $mime) => CurrentOrganization::instance()->run($org->id, fn () => MediaModel::factory()->create(['mime_type' => $mime, 'created_by_id' => 1]));
        $image = $make($this->orgA, 'image/png');
        $pdf = $make($this->orgA, 'application/pdf');
        $foreign = $make($this->orgB, 'image/png');

        $this->save(['branding' => ['logo_media_uuid' => $image->uuid]])->assertOk()->assertJsonPath('data.branding.logo_media_uuid', $image->uuid);
        $this->save(['branding' => ['logo_media_uuid' => $pdf->uuid]])->assertStatus(422);
        $this->save(['branding' => ['logo_media_uuid' => $foreign->uuid]])->assertStatus(422);
        $this->save(['branding' => ['logo_media_uuid' => null]])->assertOk()->assertJsonPath('data.branding.logo_media_uuid', null);
    }

    public function test_renaming_and_changing_the_address(): void
    {
        $h = $this->owner;
        $this->withHeaders($h)->patchJson('/api/organization', ['name' => 'Kilima Retail Ltd'])->assertOk()->assertJsonPath('data.name', 'Kilima Retail Ltd');
        $this->withHeaders($h)->patchJson('/api/organization', ['slug' => 'login'])->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->withHeaders($h)->patchJson('/api/organization', ['slug' => 'Bad Slug'])->assertStatus(422);
        $this->withHeaders($h)->patchJson('/api/organization', ['slug' => $this->orgB->slug])->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->withHeaders($h)->patchJson('/api/organization', ['name' => 'xx', 'slug' => 'ab'])->assertStatus(422);
        $this->withHeaders($h)->patchJson('/api/organization', ['slug' => 'kilima-ltd'])->assertOk()->assertJsonPath('data.slug', 'kilima-ltd');
        $this->assertSame('kilima-ltd', $this->orgA->fresh()->slug);
    }

    public function test_without_the_permission_it_is_403(): void
    {
        $viewer = $this->asMember($this->makeMember($this->orgA, 'viewer'), $this->orgA);

        $this->withHeaders($viewer)->getJson('/api/organization/settings')->assertForbidden();
    }

    public function test_a_member_without_settings_edit_can_read_but_not_write(): void
    {
        $role = $this->makeCustomRole($this->orgA, 'Reader', ['Settings.list']);
        $reader = $this->asMember($this->makeMember($this->orgA, 'viewer', [$role]), $this->orgA);

        $this->withHeaders($reader)->patchJson('/api/organization/settings', ['timezone' => 'UTC'])->assertForbidden();
        $this->withHeaders($reader)->patchJson('/api/organization', ['name' => 'Nope'])->assertForbidden();
    }

    public function test_one_organization_cannot_change_another(): void
    {
        $ownerB = $this->asMember($this->makeMember($this->orgB, 'owner'), $this->orgB);
        $this->withHeaders($ownerB)->patchJson('/api/organization', ['name' => 'Renamed by B'])->assertOk();

        $this->assertSame('Kilima Retail', $this->orgA->fresh()->name);
        $this->assertSame('Renamed by B', $this->orgB->fresh()->name);
    }

    public function test_a_member_of_one_organization_cannot_enter_another_with_the_header(): void
    {
        $stranger = $this->makeMember($this->orgA, 'owner');

        $this->withHeaders($this->asMember($stranger, $this->orgB))->getJson('/api/organization/settings')->assertStatus(403);
    }

    public function test_the_phone_lock_is_off_one_five_or_fifteen_minutes_and_the_phone_reads_it_with_the_organizations(): void
    {
        $this->save(['app_lock_minutes' => 5])->assertOk()->assertJsonPath('data.app_lock_minutes', 5);
        $this->save(['app_lock_minutes' => 7])->assertStatus(422)->assertJsonValidationErrors('app_lock_minutes');

        $mine = collect($this->getJson('/api/organizations/mine', $this->owner)->assertOk()->json('data'))->firstWhere('slug', $this->orgA->slug);
        $this->assertSame(5, $mine['app_lock_minutes']);

        // another organization keeps its own (off)
        Sanctum::actingAs($this->makeMember($this->orgB, 'owner'));
        $theirs = collect($this->getJson('/api/organizations/mine')->assertOk()->json('data'))->firstWhere('slug', $this->orgB->slug);
        $this->assertSame(0, $theirs['app_lock_minutes']);
    }
}
