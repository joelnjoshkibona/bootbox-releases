<?php

namespace App\Modules\Core\Access\ApiKeys\Tests;

use App\Modules\Core\Access\ApiKeys\ApiKeysModel;
use App\Modules\Core\Access\ApiKeys\ApiKeyUsesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** API keys through the API: a key is shown once, works only on routes opened to keys, within its scopes, its organization and its limit. */
class ApiKeysTest extends TestCase
{
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();
        // routes a product would open (or not) to keys
        Route::middleware(['api', 'auth:sanctum', 'apikey', 'permission:Locations.list'])->get('api/key-probe/places', fn () => response()->json(['org' => CurrentOrganization::instance()->id()]));
        Route::middleware(['api', 'auth:sanctum', 'apikey', 'permission:Users.list'])->get('api/key-probe/users', fn () => response()->json(['ok' => true]));
        Route::middleware(['api', 'auth:sanctum', 'permission:Locations.list'])->get('api/key-probe/closed', fn () => response()->json(['ok' => true]));
    }

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asMember($user, $org);
    }

    private function withKey(string $secret, array $more = []): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => "Bearer {$secret}", 'Accept' => 'application/json'] + $more;
    }

    public function test_a_key_is_shown_once_kept_as_a_hash_and_offered_only_open_scopes(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $as = $this->as($owner, $org);

        $list = $this->getJson('/api/api-keys', $as)->assertOk();
        $offered = $list->json('data.scopes'); // the open routes' permissions she holds (a product opens its own too)
        $this->assertContains('Locations.list', $offered);
        $this->assertContains('Users.list', $offered);
        $this->assertNotContains('Roles.delete', $offered); // no route open to keys asks for it

        $made = $this->postJson('/api/api-keys', ['name' => 'Nightly sync', 'scopes' => ['Locations.list'], 'rate_limit' => 30], $as)->assertCreated();
        $secret = (string) $made->json('data.secret');
        $this->assertMatchesRegularExpression('/^\d+\|bbk_[A-Za-z0-9]{44}$/', $secret);
        $this->assertSame(['Locations.list'], $made->json('data.scopes'));
        $this->assertSame(substr(explode('|', $secret)[1], 0, 12), $made->json('data.prefix'));

        $token = PersonalAccessToken::query()->where('name', 'apikey:Nightly sync')->sole();
        $this->assertSame(hash('sha256', explode('|', $secret)[1]), $token->token); // a hash only
        $listed = $this->getJson('/api/api-keys', $this->as($owner, $org))->assertOk()->json('data.keys');
        $this->assertCount(1, $listed);
        $this->assertArrayNotHasKey('secret', $listed[0]);
        $this->assertStringNotContainsString(explode('|', $secret)[1], json_encode($listed));

        // a permission that is not open to keys, or not held, is never a scope
        $this->postJson('/api/api-keys', ['name' => 'x', 'scopes' => ['Roles.delete']], $this->as($owner, $org))->assertStatus(422)->assertJsonValidationErrors('scopes.0');
    }

    public function test_a_key_works_only_on_open_routes_within_its_scopes_in_its_own_organization(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Another Shop');
        $owner = $this->makeMember($org, 'owner');
        $secret = $this->postJson('/api/api-keys', ['name' => 'Sync', 'scopes' => ['Locations.list']], $this->as($owner, $org))->json('data.secret');

        $this->getJson('/api/key-probe/places', $this->withKey($secret))->assertOk()->assertJsonPath('org', $org->id);
        // the header cannot move a key to another organization
        $this->getJson('/api/key-probe/places', $this->withKey($secret, ['X-Organization' => $other->slug]))->assertOk()->assertJsonPath('org', $org->id);
        $this->getJson('/api/api-keys/me', $this->withKey($secret))->assertOk()->assertJsonPath('data.name', 'Sync')->assertJsonPath('data.organization.uuid', $org->uuid);

        $this->getJson('/api/key-probe/users', $this->withKey($secret))->assertForbidden(); // open, but not in its scopes
        $this->getJson('/api/key-probe/closed', $this->withKey($secret))->assertForbidden()->assertJsonPath('message', 'This route is not open to API keys.');
        $this->getJson('/api/api-keys', $this->withKey($secret))->assertForbidden(); // the keys page is never open to keys
        $this->getJson('/api/users/list', $this->withKey($secret))->assertForbidden();

        // the same user's session is not limited by her keys
        $this->getJson('/api/key-probe/closed', $this->as($owner, $org))->assertOk();
    }

    public function test_a_key_loses_what_its_user_loses_and_fails_once_expired_or_revoked(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $role = $this->makeCustomRole($org, 'Integrations', ['ApiKeys.list', 'ApiKeys.create', 'ApiKeys.delete', 'Locations.list']);
        $member = $this->makeMember($org, 'viewer', [$role]);
        $secret = $this->postJson('/api/api-keys', ['name' => 'Sync', 'scopes' => ['Locations.list']], $this->as($member, $org))->json('data.secret');
        $this->getJson('/api/key-probe/places', $this->withKey($secret))->assertOk();

        $role->update(['permissions' => ['ApiKeys.list', 'ApiKeys.create', 'ApiKeys.delete']]);
        $this->getJson('/api/key-probe/places', $this->withKey($secret))->assertForbidden(); // her permission is checked too

        $role->update(['permissions' => ['ApiKeys.list', 'ApiKeys.create', 'ApiKeys.delete', 'Locations.list']]);
        $this->getJson('/api/key-probe/places', $this->withKey($secret))->assertOk();
        PersonalAccessToken::query()->where('name', 'apikey:Sync')->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/key-probe/places', $this->withKey($secret))->assertUnauthorized();

        $second = $this->postJson('/api/api-keys', ['name' => 'Second', 'scopes' => ['Locations.list'], 'expires_at' => now()->addMonth()->toDateString()], $this->as($member, $org))->assertCreated();
        $this->getJson('/api/key-probe/places', $this->withKey($second->json('data.secret')))->assertOk();
        $this->deleteJson('/api/api-keys/'.$second->json('data.uuid'), [], $this->as($member, $org))->assertOk();
        $this->getJson('/api/key-probe/places', $this->withKey($second->json('data.secret')))->assertUnauthorized();
        $this->assertFalse(ApiKeysModel::withoutGlobalScopes()->where('uuid', $second->json('data.uuid'))->exists());
    }

    public function test_a_key_has_its_own_limit_and_every_call_is_recorded_with_its_real_status(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $made = $this->postJson('/api/api-keys', ['name' => 'Busy', 'scopes' => ['Locations.list'], 'rate_limit' => 2], $this->as($owner, $org))->json('data');

        $this->getJson('/api/key-probe/places', $this->withKey($made['secret']))->assertOk();
        $this->getJson('/api/key-probe/closed', $this->withKey($made['secret']))->assertForbidden();
        $this->getJson('/api/key-probe/places', $this->withKey($made['secret']))->assertOk();
        $this->getJson('/api/key-probe/places', $this->withKey($made['secret']))->assertStatus(429)->assertHeader('Retry-After');

        $key = ApiKeysModel::withoutGlobalScopes()->where('uuid', $made['uuid'])->sole();
        $uses = ApiKeyUsesModel::query()->where('api_key_id', $key->id)->orderBy('id')->get();
        $this->assertSame([200, 403, 200, 429], $uses->pluck('status')->all());
        $this->assertSame('/api/key-probe/closed', $uses[1]->path);

        ApiKeyUsesModel::query()->where('id', $uses[0]->id)->update(['created_at' => now()->subDays(31)]);
        Artisan::call('api-keys:prune');
        $this->assertSame(3, ApiKeyUsesModel::query()->where('api_key_id', $key->id)->count());
    }

    public function test_a_user_sees_her_own_keys_and_manage_all_sees_and_revokes_every_one(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $role = $this->makeCustomRole($org, 'Integrations', ['ApiKeys.list', 'ApiKeys.create', 'ApiKeys.delete', 'Locations.list']);
        $member = $this->makeMember($org, 'viewer', [$role]);
        $hers = $this->postJson('/api/api-keys', ['name' => 'Hers', 'scopes' => ['Locations.list']], $this->as($member, $org))->json('data.uuid');
        $this->postJson('/api/api-keys', ['name' => 'Owners', 'scopes' => []], $this->as($owner, $org))->assertCreated();

        $this->assertSame(['Hers'], array_column($this->getJson('/api/api-keys', $this->as($member, $org))->json('data.keys'), 'name'));
        $all = $this->getJson('/api/api-keys', $this->as($owner, $org))->assertJsonPath('data.all', true)->json('data.keys');
        $this->assertSame(['Owners', 'Hers'], array_column($all, 'name'));
        $ownersKey = $all[0]['uuid'];
        $this->deleteJson("/api/api-keys/{$ownersKey}", [], $this->as($member, $org))->assertNotFound(); // not hers
        $this->deleteJson("/api/api-keys/{$hers}", [], $this->as($owner, $org))->assertOk(); // manageAll
        $this->assertSame(0, DB::table('personal_access_tokens')->where('name', 'apikey:Hers')->count());
    }
}
