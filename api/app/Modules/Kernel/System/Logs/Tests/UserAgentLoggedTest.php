<?php

namespace App\Modules\Kernel\System\Logs\Tests;

use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\System\Logs\LoginHistoryModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A request is logged whatever User-Agent it sends: none at all (a script, a health check) or one longer than the column
 * holds. request_logs.user_agent takes no null, and login_history.user_agent and request_logs.user_agent hold 255
 * characters: on MySQL either insert failed ("Column 'user_agent' cannot be null", "Data too long") and the row was
 * lost. SQLite takes both, so run this on MySQL too (composer run test:mysql -- --filter=UserAgentLoggedTest).
 */
class UserAgentLoggedTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_request_with_no_user_agent_or_a_long_one_is_logged(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
        $long = 'Mozilla/5.0 '.str_repeat('x', 388);

        $this->withServerVariables(['HTTP_USER_AGENT' => null])->withHeader('X-Request-ID', 'no-agent-1')
            ->postJson('/api/media/create', [])->assertStatus(422);
        $this->withServerVariables(['HTTP_USER_AGENT' => $long])->withHeader('X-Request-ID', 'long-agent-1')
            ->postJson('/api/media/create', [])->assertStatus(422);

        $this->assertSame('', RequestLogsModel::query()->where('request_id', 'no-agent-1')->value('user_agent'));
        $this->assertSame(mb_substr($long, 0, 255), RequestLogsModel::query()->where('request_id', 'long-agent-1')->value('user_agent'));
    }

    public function test_a_sign_in_with_a_long_user_agent_is_in_the_login_history(): void
    {
        Mail::fake();
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor', [], null, [
            'username' => 'amina', 'email' => 'amina@example.com', 'password' => Hash::make('Old!Passw0rd'), 'status_id' => StatusesModel::ACTIVE,
        ]);
        $token = Str::random(64);
        TrustedDeviceModel::query()->create([
            'user_id' => $user->id, 'token_hash' => TrustedDeviceModel::hash($token), 'device_name' => 'Chrome on Android',
            'ip' => '41.59.0.10', 'last_used_at' => now(), 'expires_at' => now()->addDays(30),
        ]);
        $long = 'Mozilla/5.0 (Linux; Android 14) Chrome/120.0 '.str_repeat('y', 360);

        $this->withServerVariables(['HTTP_USER_AGENT' => $long])
            ->postJson('/api/auth/login', ['username' => 'amina', 'password' => 'Old!Passw0rd', 'device_token' => $token])
            ->assertOk()->assertJsonPath('data.next', 'done');

        $this->assertSame(mb_substr($long, 0, 255), LoginHistoryModel::query()->where('user_id', $user->id)->latest('id')->value('user_agent'));
    }
}
