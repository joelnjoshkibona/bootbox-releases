<?php

namespace App\Platform\Support\Notify\Tests;

use App\Modules\Kernel\Users\UserDeviceTokens\Services\DeviceTokenRegisterService;
use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Notify\FcmSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** what the server sends a phone through Firebase, and when a phone is switched off. */
class FcmSenderTest extends TestCase
{
    use WorksInOrganizations;

    private UsersModel $viewer;

    private UsersModel $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $org = $this->makeOrganization('Kilima Retail');
        $this->viewer = $this->makeMember($org, 'viewer');
        $this->owner = $this->makeMember($org, 'owner');
        config(['firebase.project_id' => 'bootbox-demo']);
        FcmSender::$accessToken = fn () => 'access-token';
    }

    protected function tearDown(): void
    {
        FcmSender::$accessToken = null;
        parent::tearDown();
    }

    private function phone(string $token): UserDeviceTokensModel
    {
        return app(DeviceTokenRegisterService::class)->register($this->viewer->id, ['platform' => 'android', 'token' => $token, 'device_name' => 'Infinix X692']);
    }

    private function active(UserDeviceTokensModel $row): bool
    {
        return (bool) UserDeviceTokensModel::withTrashed()->find($row->id)->is_active;
    }

    public function test_it_sends_a_data_message_with_high_priority_and_a_day_to_live(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/bootbox-demo/messages/1'])]);
        $row = $this->phone('token-1');

        $sent = FcmSender::send([$row], ['title' => 'Close TK-0001 waits for you', 'body' => 'Rehema: "wrong location"', 'action_url' => '/kilima-retail/approvals/abc', 'notification_id' => 42], $this->viewer->id);

        $this->assertSame(1, $sent);
        Http::assertSent(function (Request $request) {
            $message = $request->data()['message'];

            return $request->url() === 'https://fcm.googleapis.com/v1/projects/bootbox-demo/messages:send'
                && $request->hasHeader('Authorization', 'Bearer access-token')
                && $message['token'] === 'token-1'
                && $message['data'] === ['title' => 'Close TK-0001 waits for you', 'body' => 'Rehema: "wrong location"', 'action_url' => '/kilima-retail/approvals/abc', 'notification_id' => '42']
                && $message['android'] === ['priority' => 'high', 'ttl' => '86400s']
                && ! isset($message['notification']);
        });
        $this->assertTrue($this->active($row));
    }

    public function test_a_token_firebase_says_is_gone_is_switched_off(): void
    {
        Http::fake([
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                ->push(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'The registration token is not a valid FCM registration token']], 400)
                ->push(['name' => 'ok']),
        ]);
        [$a, $b, $c] = [$this->phone('gone'), $this->phone('garbage'), $this->phone('fine')];

        $this->assertSame(1, FcmSender::send([$a, $b, $c], ['title' => 'x', 'body' => 'y'], $this->viewer->id));

        $this->assertFalse($this->active($a));
        $this->assertFalse($this->active($b));
        $this->assertTrue($this->active($c));
    }

    public function test_a_trouble_that_says_nothing_about_the_phone_keeps_it(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push(['error' => ['code' => 503, 'status' => 'UNAVAILABLE']], 503)->push(['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED']], 429)->push(['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED']], 403)->push(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'Invalid JSON payload received.']], 400)]);
        $rows = array_map(fn ($t) => $this->phone($t), ['t1', 't2', 't3', 't4']);

        $this->assertSame(0, FcmSender::send($rows, ['title' => 'x', 'body' => 'y'], $this->viewer->id));

        foreach ($rows as $row) {
            $this->assertTrue($this->active($row), 'a phone is kept when Firebase\'s answer is not about the phone');
        }
    }

    public function test_nothing_is_sent_without_a_project_or_an_access_token(): void
    {
        Http::fake();
        $row = $this->phone('token-1');

        config(['firebase.project_id' => null]);
        $this->assertSame(0, FcmSender::send([$row], ['title' => 'x'], $this->viewer->id));

        config(['firebase.project_id' => 'bootbox-demo']);
        FcmSender::$accessToken = fn () => null;
        $this->assertSame(0, FcmSender::send([$row], ['title' => 'x'], $this->viewer->id));

        Http::assertNothingSent();
    }

    public function test_the_credentials_path_is_the_apis_own_unless_it_is_absolute(): void
    {
        config(['firebase.credentials_file' => 'storage/app/firebase/service-account.json']);
        $this->assertSame(base_path('storage/app/firebase/service-account.json'), FcmSender::credentialsFile());

        config(['firebase.credentials_file' => '/etc/bootbox/firebase.json']);
        $this->assertSame('/etc/bootbox/firebase.json', FcmSender::credentialsFile());
    }

    public function test_a_phone_registered_by_another_user_on_the_same_phone_follows_the_new_user(): void
    {
        $row = $this->phone('shared-phone');
        app(DeviceTokenRegisterService::class)->register($this->owner->id, ['platform' => 'android', 'token' => 'shared-phone', 'device_name' => 'Infinix X692']);

        $this->assertSame($this->owner->id, (int) UserDeviceTokensModel::find($row->id)->user_id);
        $this->assertSame(1, UserDeviceTokensModel::where('token', 'shared-phone')->count());
    }
}
