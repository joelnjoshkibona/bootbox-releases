<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\Services\Security\TwoStepOwed;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * An organization that requires two-step verification: a user who signed in with a password and has no authenticator
 * app gets nothing of the organization until they set one up, from the profile; then everything opens. Signing in with
 * Google is both steps already, and an organization that does not require it, and a new one, stop nobody.
 */
class TwoStepRequiredTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_user_without_the_app_sets_it_up_before_working_in_an_organization_that_requires_it(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $rehema = $this->makeUserIn($org, 'viewer');
        $headers = $this->asUserIn($rehema, $org);

        // not required: the emailed code is enough
        $this->getJson('/api/profile/locations', $headers)->assertOk();
        $this->getJson('/api/profile', $headers)->assertOk()->assertJsonPath('data.two_step_owed', false);

        CurrentOrganization::instance()->run($org->id, fn () => OrganizationSettings::put('require_2fa', 'true'));

        // required: the organization's data is refused, with the reason the app shows the setup step for
        $this->getJson('/api/profile/locations', $headers)->assertForbidden()->assertJsonPath('reason', 'two_step_required');
        $this->getJson('/api/profile', $headers)->assertOk()->assertJsonPath('data.two_step_owed', true);
        $this->getJson('/api/organizations/mine', $headers)->assertOk(); // another organization can still be opened
        $this->getJson('/api/settings/public', $headers)->assertOk(); // open to anyone, like the phone app's update check and its error reports: never refused

        // the step: start, then the app's code
        $secret = $this->postJson('/api/profile/two-factor', [], $headers)->assertOk()->json('data.secret');
        $this->postJson('/api/profile/two-factor/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)], $headers)->assertOk();
        $this->app['auth']->forgetGuards(); // the next request reads the user again, as a new one would

        $this->getJson('/api/profile', $headers)->assertOk()->assertJsonPath('data.two_step_owed', false);
        $this->getJson('/api/profile/locations', $headers)->assertOk();
    }

    public function test_signing_in_with_google_counts_as_two_step_and_a_new_organization_does_not_require_it(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        CurrentOrganization::instance()->run($org->id, fn () => OrganizationSettings::put('require_2fa', 'true'));
        $omari = $this->makeUserIn($org, 'viewer');
        $google = $omari->createToken('test', ['*', TwoStepOwed::BY_METHOD])->plainTextToken;
        $this->getJson('/api/profile/locations', $this->asUserIn($omari, $org, $google))->assertOk();

        // an organization created now starts with it off: its Owner, with no app, works in it at once
        $owner = $this->makeUserIn($org, 'viewer');
        $headers = ['Authorization' => 'Bearer '.$owner->createToken('test')->plainTextToken, 'Accept' => 'application/json'];
        $slug = $this->postJson('/api/organizations/create', ['name' => 'Moshi Traders', 'slug' => 'moshi-traders'], $headers)->assertSuccessful()->json('data.slug') ?? 'moshi-traders';
        $this->getJson('/api/profile/locations', $headers + ['X-Organization' => $slug])->assertOk();
    }
}
