<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The user's language: they choose it (Profile, the avatar menu), the API answers in it, and mail to them is written in
 * it. A request is answered in ?lang=, else the user's choice, else Accept-Language, else the organization's Language
 * setting, else English.
 */
class UserLanguageTest extends TestCase
{
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('api')->get('/api/test-locale', fn () => ['locale' => app()->getLocale()]);
    }

    /** The language a request is answered in; with no Accept-Language unless it sends one (a test request sends en-us). */
    private function localeAs(array $headers): string
    {
        $this->app['auth']->forgetGuards();

        return (string) $this->getJson('/api/test-locale', $headers + ['Accept-Language' => ''])->json('locale');
    }

    public function test_the_user_chooses_their_language_and_the_profile_offers_the_products(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeMember($org, 'viewer');
        $as = $this->asMember($user, $org);

        $profile = $this->getJson('/api/profile', $as)->assertOk()->json('data');
        $this->assertNull($profile['language']);
        $this->assertSame([['code' => 'en', 'name' => 'English'], ['code' => 'sw', 'name' => 'Kiswahili']], $profile['languages']);

        $this->putJson('/api/profile/language', ['language' => 'sw'], $as)->assertOk()->assertJsonPath('data.language', 'sw');
        $this->assertSame('sw', $user->fresh()->language);
        $this->putJson('/api/profile/language', ['language' => 'fr'], $as)->assertStatus(422);
        $this->putJson('/api/profile/language', ['language' => null], $as)->assertOk();
        $this->assertNull($user->fresh()->language);
    }

    public function test_a_request_speaks_lang_then_the_users_choice_then_the_browsers_then_the_organizations_then_english(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeMember($org, 'viewer');
        $as = $this->asMember($user, $org);

        $this->assertSame('en', $this->localeAs($as));
        $this->assertSame('sw', $this->localeAs($as + ['Accept-Language' => 'sw-TZ,sw;q=0.9']));

        // the organization's setting: for a request that names none
        SettingsModel::withoutGlobalScopes()->create(['organization_id' => $org->id, 'key' => 'language', 'group' => 'general', 'label' => 'Language', 'type' => 'select', 'value' => 'sw']);
        Cache::flush();
        $this->assertSame('sw', $this->localeAs($as));
        $this->assertSame('en', $this->localeAs($as + ['Accept-Language' => 'en-GB']), 'the browser before the organization');

        // the user's choice before the browser's; ?lang= before both
        $user->update(['language' => 'en']);
        $this->assertSame('en', $this->localeAs($as + ['Accept-Language' => 'sw']));
        $user->update(['language' => 'sw']);
        $this->assertSame('sw', $this->localeAs($as + ['Accept-Language' => 'en']));
        $this->assertSame('en', $this->localeAsQuery($as, 'en'), '?lang= before the user\'s choice');
    }

    private function localeAsQuery(array $headers, string $lang): string
    {
        $this->app['auth']->forgetGuards();

        return (string) $this->getJson("/api/test-locale?lang={$lang}", $headers + ['Accept-Language' => ''])->json('locale');
    }

    public function test_mail_to_a_user_is_written_in_their_language(): void
    {
        $user = UsersModel::factory()->create(['language' => 'sw']);
        $this->assertSame('sw', $user->preferredLocale());
        $user->language = 'fr'; // not one of the product's
        $this->assertNull($user->preferredLocale());
        $user->language = null;
        $this->assertNull($user->preferredLocale());
    }
}
