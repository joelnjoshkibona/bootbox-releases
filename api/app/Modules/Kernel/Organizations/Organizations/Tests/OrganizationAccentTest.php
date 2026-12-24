<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Organizations\Organizations\AccentTokens;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** an organization's accent is a preset key or any #rrggbb (blue by default), stored with its derived tokens; saving it never touches the logo or footer. */
class OrganizationAccentTest extends TestCase
{
    use WorksInOrganizations;

    public function test_create_accepts_a_preset_or_a_color_and_defaults_to_blue(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Sanctum::actingAs(UsersModel::factory()->create());

        foreach (OrganizationSettings::ACCENTS as $accent) {
            $this->postJson('/api/organizations/create', ['name' => "Shop {$accent}", 'slug' => "shop-{$accent}", 'accent' => $accent])
                ->assertCreated()->assertJsonPath('data.accent', $accent);
        }
        $this->assertSame(['teal', 'blue', 'violet', 'rose', 'amber', 'slate'], OrganizationSettings::ACCENTS);

        $this->postJson('/api/organizations/create', ['name' => 'Deep Green', 'slug' => 'deep-green', 'accent' => '#166445'])
            ->assertCreated()->assertJsonPath('data.accent', '#166445')->assertJsonPath('data.accent_tokens', AccentTokens::derive('#166445'));

        foreach (['green', 'Blue', 'indigo', '#2563e', '2563eb', '#2563ebff', '#gggggg', 'violet '.'x', 'x'] as $bad) {
            $this->postJson('/api/organizations/create', ['name' => 'Bad', 'slug' => 'bad-accent', 'accent' => $bad])
                ->assertStatus(422)->assertJsonValidationErrors(['accent' => 'Pick a preset or a color like #166445.']);
        }
        $this->assertNull(Organizations::findBySlug('bad-accent'));

        // the product's default, whatever new_product.py wrote (a preset or a color)
        $default = AccentTokens::normalize(OrganizationSettings::defaultAccent());
        $this->postJson('/api/organizations/create', ['name' => 'No Accent', 'slug' => 'no-accent'])->assertCreated()
            ->assertJsonPath('data.accent', $default)->assertJsonPath('data.accent_tokens', AccentTokens::derive($default));
        CurrentOrganization::instance()->run(Organizations::findBySlug('no-accent'), fn () => $this->assertSame($default, SettingsModel::getSetting('branding')['accent']));
    }

    public function test_the_settings_patch_accepts_a_preset_or_a_color(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asMember($this->makeMember($org, 'owner'), $org);
        $patch = function (string $accent) use ($headers) {
            $this->app['auth']->forgetGuards();

            return $this->withHeaders($headers)->patchJson('/api/organization/settings', ['branding' => ['accent' => $accent]]);
        };

        foreach (OrganizationSettings::ACCENTS as $accent) {
            $patch($accent)->assertOk()->assertJsonPath('data.branding.accent', $accent);
        }
        foreach (['green', 'Violet', 'my-brand', 'x', '#12345', 'rgb(0,0,0)'] as $bad) { // 'my-brand' passed the old regex
            $patch($bad)->assertStatus(422)->assertJsonValidationErrors(['accent' => 'Pick a preset or a color like #166445.']);
        }
        $this->assertSame('slate', CurrentOrganization::instance()->run($org, fn () => SettingsModel::getSetting('branding')['accent']));

        // any color, stored in lower case with its tokens; a failing one is adjusted, never refused
        $patch('#FFD400')->assertOk()->assertJsonPath('data.branding.accent', '#ffd400')
            ->assertJsonPath('data.branding.accent_tokens.adjusted', ['from' => '#ffd400', 'to' => '#877100'])
            ->assertJsonPath('data.branding.accent_tokens.l', '50 100% 26.5%');
        CurrentOrganization::instance()->run($org, function () {
            $branding = SettingsModel::getSetting('branding');
            $this->assertSame('#ffd400', $branding['accent']);
            $this->assertEquals(AccentTokens::derive('#ffd400'), $branding['accent_tokens']);
        });
    }

    public function test_put_branding_keeps_the_logo_and_the_footer(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $image = CurrentOrganization::instance()->run($org, fn () => MediaModel::factory()->create(['mime_type' => 'image/png']));
        $headers = $this->asMember($this->makeMember($org, 'owner'), $org);
        $patch = function (array $branding) use ($headers) {
            $this->app['auth']->forgetGuards();

            return $this->withHeaders($headers)->patchJson('/api/organization/settings', ['branding' => $branding])->assertOk();
        };
        $patch(['logo_media_uuid' => $image->uuid]);
        $patch(['email_footer_html' => '<p>Call us</p>']);

        CurrentOrganization::instance()->run($org, function () use ($image) {
            OrganizationSettings::putBranding('rose');

            $branding = SettingsModel::getSetting('branding');
            $this->assertSame('rose', $branding['accent']);
            $this->assertSame($image->uuid, $branding['logo_media_uuid']);
            $this->assertSame('<p>Call us</p>', $branding['email_footer_html']);
        });
    }

    public function test_put_branding_for_an_organization_without_its_own_row_writes_only_the_accent(): void
    {
        $org = $this->makeOrganization('Kilima Retail');

        CurrentOrganization::instance()->run($org, function () {
            OrganizationSettings::putBranding('amber');
            $this->assertEquals(['accent' => 'amber', 'accent_tokens' => AccentTokens::derive('amber')], SettingsModel::getSetting('branding'));
        });
    }

    public function test_the_derivation_reproduces_the_kit_vectors(): void
    {
        // the kit's accent vectors, as of the kit version in the name (the release check keeps the parts' copies equal)
        $vectors = json_decode(file_get_contents(base_path('tests/fixtures/accent-vectors.kit-2.1.0.json')), true);
        $this->assertGreaterThan(50, count($vectors['cases']));
        $this->assertSame(['text' => 4.5, 'ui' => 3, 'curtain' => 6], $vectors['rules']);
        foreach ($vectors['cases'] as $case) {
            $this->assertSame($case['tokens'], AccentTokens::derive($case['input']), $case['input']);
        }
    }

    public function test_every_preset_and_random_colors_pass_all_six_rules_after_derivation(): void
    {
        mt_srand(46);
        $values = array_merge(OrganizationSettings::ACCENTS, array_map(fn () => sprintf('#%06x', mt_rand(0, 0xFFFFFF)), range(1, 5000)));
        foreach ($values as $value) {
            foreach (AccentTokens::checks(AccentTokens::derive($value)) as $check) {
                $this->assertTrue($check['pass'], "{$value}: {$check['theme']} {$check['what']} {$check['ratio']} < {$check['min']}");
            }
        }
        $this->assertSame(array_keys(AccentTokens::PRESETS), OrganizationSettings::ACCENTS);
        foreach (['', 'green', '#abc', '#12345g', 'ffd400', null] as $bad) {
            $this->assertFalse(AccentTokens::isAccent($bad));
            $this->assertNull(AccentTokens::derive($bad));
        }
    }

    public function test_an_older_row_with_only_a_key_still_gets_its_tokens(): void
    {
        $this->assertEquals(AccentTokens::derive('rose'), OrganizationSettings::tokensOf(['accent' => 'rose']));
        $this->assertEquals(AccentTokens::derive('#166445'), OrganizationSettings::tokensOf(['accent' => '#166445', 'accent_tokens' => AccentTokens::derive('teal')]));
        $this->assertNull(OrganizationSettings::tokensOf([]));
    }

    public function test_the_product_default_is_a_valid_accent_and_the_web_and_phone_have_the_same_one(): void
    {
        $this->assertTrue(AccentTokens::isAccent(OrganizationSettings::defaultAccent()));
        $this->assertSame(json_decode((string) file_get_contents(base_path('brand/brand.json')), true)['accent'], OrganizationSettings::defaultAccent(), 'it is the product\'s brand/brand.json');
        // each app beside the api that the product has (an api used alone has none)
        foreach (['web', 'phone'] as $app) {
            if (! is_file(base_path("../{$app}/brand/brand.json")) || ! is_file(base_path('../kit.json'))) {
                continue;
            }
            $brand = json_decode((string) file_get_contents(base_path("../{$app}/brand/brand.json")), true);
            $this->assertSame(OrganizationSettings::defaultAccent(), $brand['accent'], "{$app}/brand/brand.json has the product's default accent");
        }
    }
}
