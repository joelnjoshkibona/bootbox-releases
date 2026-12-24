<?php

namespace App\Modules\Kernel\System\Logs\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The Logs pages' API (platform tool): activity of every organization, errors, requests, the details and the timeline. */
class PlatformLogsApiTest extends TestCase
{
    use WorksInOrganizations;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $developer = UsersModel::find(UsersModel::DEVELOPER);
        $home = CurrentOrganization::instance()->outside(fn () => LocationsModel::withoutGlobalScopes()->find(
            UserLocationsModel::withoutGlobalScopes()->where('user_id', $developer->id)->where('is_primary', true)->value('location_id')
        ));
        $this->headers = $this->asUserIn($developer, $home);
    }

    private function get_(string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson($url, $this->headers);
    }

    private function post_(string $url, array $body = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson($url, $body, $this->headers);
    }

    private function filter(string $key, string $operator, mixed $value): array
    {
        return ['filters' => [$key => ['operator' => $operator, 'value' => $value]]];
    }

    private function activity(array $attributes = []): ActivityLogsModel
    {
        return ActivityLogsModel::create($attributes + ['request_id' => 'r-'.uniqid(), 'module' => 'RolesModel', 'action' => 'create', 'type' => 'SYS_LOG', 'message' => 'create', 'new_data' => json_encode(['name' => 'Auditors'])])->fresh();
    }

    private function request(array $attributes = []): RequestLogsModel
    {
        return RequestLogsModel::create($attributes + [
            'request_id' => 'req-'.uniqid(), 'url' => 'https://x.test/api/forms/list', 'route_name' => 'forms.list', 'method' => 'GET',
            'headers' => json_encode(['accept' => ['application/json']]), 'payload' => json_encode(['page' => 1]), 'ip_address' => '10.0.0.1', 'user_agent' => 'PHPUnit',
            'response_status' => 200, 'response_body' => json_encode(['status' => true]), 'duration' => 12,
        ])->fresh();
    }

    public function test_the_activity_list_names_the_organization_and_declares_its_filters(): void
    {
        $mlimani = $this->makeOrganization('Mlimani');
        $kaskazini = $this->makeOrganization('Kaskazini');
        $a = $this->activity(['organization_id' => $mlimani->id, 'module' => 'FormsModel', 'action' => 'update', 'message' => 'published the zebra form']);
        $b = $this->activity(['organization_id' => $kaskazini->id, 'user_id' => UsersModel::DEVELOPER]);
        $platform = $this->activity(['organization_id' => null, 'module' => 'SettingsModel']);

        $json = $this->post_('/api/logs/activity/list')->assertOk()->json('data');
        $rows = collect($json['data'])->keyBy('uuid');

        $this->assertSame(['uuid' => $mlimani->uuid, 'name' => 'Mlimani'], $rows[$a->uuid]['organization']);
        $this->assertSame('Kaskazini', $rows[$b->uuid]['organization']['name']);
        $this->assertNull($rows[$platform->uuid]['organization']);
        $this->assertSame(UsersModel::DEVELOPER, (string) $rows[$b->uuid]['user']['id']);
        $this->assertArrayHasKey('uuid', $rows[$b->uuid]['user']);
        $this->assertSame('Updated form', $rows[$a->uuid]['summary']);
        $this->assertArrayNotHasKey('old_data', $rows[$a->uuid]);
        $this->assertArrayNotHasKey('new_data', $rows[$a->uuid]);
        $this->assertSame(['search', 'module', 'action', 'organization_id', 'request_id', 'created_at'], array_column($json['filterFields'], 'key'));
        $organizations = collect(collect($json['filterFields'])->firstWhere('key', 'organization_id')['options'])->pluck('label');
        $this->assertTrue($organizations->contains('Mlimani') && $organizations->contains('Kaskazini'));
        $this->assertContains('FormsModel', array_column(collect($json['filterFields'])->firstWhere('key', 'module')['options'], 'value'));
    }

    public function test_the_activity_list_searches_and_filters_across_organizations(): void
    {
        $mlimani = $this->makeOrganization('Mlimani');
        $kaskazini = $this->makeOrganization('Kaskazini');
        $a = $this->activity(['organization_id' => $mlimani->id, 'module' => 'FormsModel', 'message' => 'published the zebra form']);
        $b = $this->activity(['organization_id' => $kaskazini->id, 'module' => 'RolesModel', 'action' => 'delete']);
        $uuids = fn (array $body) => array_column($this->post_('/api/logs/activity/list', $body)->assertOk()->json('data.data'), 'uuid');

        $this->assertSame([$a->uuid], $uuids($this->filter('search', 'contains', 'zebra')));
        $this->assertSame([$b->uuid], $uuids($this->filter('organization_id', 'eq', $kaskazini->id)));
        $this->assertSame([$b->uuid], $uuids($this->filter('action', 'eq', 'delete')));
        $this->assertSame([$a->uuid], $uuids($this->filter('module', 'eq', 'FormsModel')));
        $this->assertSame([$b->uuid], $uuids($this->filter('search', 'contains', $b->request_id)), 'search covers the request id');
    }

    public function test_an_activity_entry_is_viewed_with_decoded_data_changes_organization_and_user(): void
    {
        $org = $this->makeOrganization('Mlimani');
        $entry = $this->activity([
            'organization_id' => $org->id, 'user_id' => UsersModel::DEVELOPER, 'action' => 'update', 'module' => 'LocationsModel',
            'old_data' => json_encode(['id' => 3, 'name' => 'Old', 'updated_at' => 'a']), 'new_data' => json_encode(['id' => 3, 'name' => 'New', 'updated_at' => 'b']),
        ]);

        $data = $this->get_("/api/logs/activity/{$entry->uuid}/view")->assertOk()->json('data');

        $this->assertSame('Old', $data['old_data']['name']);
        $this->assertSame('New', $data['new_data']['name']);
        $this->assertSame([['field' => 'name', 'old' => 'Old', 'new' => 'New']], $data['changes']);
        $this->assertSame(['uuid' => $org->uuid, 'name' => 'Mlimani'], $data['organization']);
        $this->assertSame('Updated location', $data['summary']);
        $this->assertSame(UsersModel::DEVELOPER, (string) $data['user']['id']);
        $this->get_('/api/logs/activity/'.Str::uuid().'/view')->assertNotFound();
    }

    public function test_the_error_list_searches_filters_by_module_and_leaves_the_trace_to_the_details(): void
    {
        $a = ErrorLogsModel::create(['request_id' => 'e1', 'module' => 'Billing', 'action' => 'Charge', 'message' => 'Card declined by gateway', 'stack_trace' => '#0 a', 'context' => ['url' => 'https://x']]);
        $b = ErrorLogsModel::create(['request_id' => 'e2', 'module' => 'Mail', 'action' => 'Send', 'message' => 'SMTP timeout', 'stack_trace' => '#0 b', 'context' => []]);
        $a = $a->fresh();
        $b = $b->fresh();
        $uuids = fn (array $body) => array_column($this->post_('/api/logs/errors/list', $body)->assertOk()->json('data.data'), 'uuid');

        $json = $this->post_('/api/logs/errors/list')->assertOk()->json('data');
        $this->assertSame(['search', 'module', 'request_id', 'created_at'], array_column($json['filterFields'], 'key'));
        $this->assertSame(['id', 'uuid', 'request_id', 'module', 'action', 'message', 'created_at'], array_keys($json['data'][0]));
        $this->assertSame([$a->uuid], $uuids($this->filter('search', 'contains', 'declined')));
        $this->assertSame([$b->uuid], $uuids($this->filter('search', 'contains', 'Mail')));
        $this->assertSame([$b->uuid], $uuids($this->filter('module', 'eq', 'Mail')));
        $this->assertSame([$a->uuid], $uuids($this->filter('search', 'contains', 'e1')));
    }

    public function test_an_error_is_viewed_with_its_context_as_an_object_and_a_link_to_its_request(): void
    {
        $request = $this->request(['request_id' => 'rq-err']);
        $withContext = ErrorLogsModel::create(['request_id' => 'rq-err', 'module' => 'System', 'action' => 'Handler', 'message' => 'boom', 'stack_trace' => '#0 trace', 'context' => ['url' => 'https://x', 'body' => ['a' => 1]]])->fresh();
        $empty = ErrorLogsModel::create(['request_id' => 'none', 'module' => 'System', 'action' => 'Handler', 'message' => 'quiet', 'stack_trace' => '-', 'context' => []])->fresh();

        $data = $this->get_("/api/logs/errors/{$withContext->uuid}/view")->assertOk()->json('data');
        $this->assertSame(['https://x', 1, '#0 trace', $request->uuid], [$data['context']['url'], $data['context']['body']['a'], $data['stack_trace'], $data['request_log_uuid']]);

        $response = $this->get_("/api/logs/errors/{$empty->uuid}/view")->assertOk();
        $this->assertStringContainsString('"context":{}', $response->getContent());
        $this->assertNull($response->json('data.request_log_uuid'));
    }

    public function test_the_request_list_searches_filters_by_method_and_status_class_and_leaves_heavy_fields_out(): void
    {
        $ok = $this->request(['url' => 'https://x.test/api/zebra/list', 'method' => 'GET', 'response_status' => 200]);
        $notFound = $this->request(['url' => 'https://x.test/api/missing', 'method' => 'GET', 'response_status' => 404]);
        $boom = $this->request(['url' => 'https://x.test/api/boom', 'method' => 'POST', 'response_status' => 503, 'user_id' => UsersModel::DEVELOPER]);
        $uuids = fn (array $body) => array_column($this->post_('/api/logs/requests/list', $body)->assertOk()->json('data.data'), 'uuid');
        $mine = fn (array $uuids) => array_values(array_intersect($uuids, [$ok->uuid, $notFound->uuid, $boom->uuid])); // the test's own requests are logged too

        $json = $this->post_('/api/logs/requests/list', $this->filter('search', 'contains', 'zebra'))->assertOk()->json('data');
        $this->assertSame([$ok->uuid], array_column($json['data'], 'uuid'));
        $this->assertSame(['search', 'method', 'status_class', 'url', 'created_at'], array_column($json['filterFields'], 'key'));
        $this->assertSame(['id', 'uuid', 'request_id', 'method', 'url', 'route_name', 'response_status', 'duration', 'ip_address', 'user_id', 'created_at', 'user'], array_keys($json['data'][0]));

        $this->assertSame([$boom->uuid], $mine($uuids($this->filter('method', 'eq', 'POST'))));
        $this->assertSame([$notFound->uuid], $mine($uuids($this->filter('status_class', 'eq', '4xx'))));
        $this->assertSame([$boom->uuid], $mine($uuids($this->filter('status_class', 'eq', '5xx'))));
        $this->assertEqualsCanonicalizing([$notFound->uuid, $boom->uuid], $mine($uuids($this->filter('status_class', 'in', ['4xx', '5xx']))));
        $this->assertSame(UsersModel::DEVELOPER, (string) $this->post_('/api/logs/requests/list', $this->filter('search', 'contains', '/api/boom'))->json('data.data.0.user.id'));
    }

    public function test_a_request_is_viewed_with_objects_user_and_queued_jobs_live_and_finished(): void
    {
        $request = $this->request(['request_id' => 'rq-view', 'user_id' => UsersModel::DEVELOPER, 'response_body' => '<html>Server Error</html>', 'payload' => json_encode([])]);
        $typeId = (int) QueueJobTypesModel::query()->where('key', 'notification.send')->value('id');
        $conn = DB::connection('logs_'.env('DB_DRIVER', 'sqlite'));
        $row = fn (string $status, array $extra = []) => $extra + ['uuid' => (string) Str::uuid(), 'status' => $status, 'queue_job_type_id' => $typeId, 'queue' => 'default', 'channel' => 'default', 'request_id' => 'rq-view', 'queued_at' => now()->subMinute(), 'created_at' => time()];
        $live = $row('PENDING');
        $done = $row('FAILED', ['id' => 1, 'error_message' => 'It broke', 'error_trace' => '#0']);
        $conn->table('queue_job_runs')->insert($live);
        $conn->table('queue_job_logs')->insert($done);

        $response = $this->get_("/api/logs/requests/{$request->uuid}/view")->assertOk();
        $data = $response->json('data');

        $this->assertSame(['application/json'], $data['headers']['accept']);
        $this->assertStringContainsString('"payload":{}', $response->getContent());
        $this->assertSame('<html>Server Error</html>', $data['response_body'], 'a body that is not JSON stays text');
        $this->assertSame(UsersModel::DEVELOPER, (string) $data['user']['id']);
        $this->assertEqualsCanonicalizing([$live['uuid'], $done['uuid']], array_column($data['queued_jobs'], 'uuid'));
        $failed = collect($data['queued_jobs'])->firstWhere('uuid', $done['uuid']);
        $this->assertSame(['notification.send', 'FAILED', 'It broke'], [$failed['job_type_key'], $failed['status'], $failed['error_message']]);

        $json = $this->get_("/api/logs/requests/{$this->request(['request_id' => 'rq-json'])->uuid}/view")->json('data');
        $this->assertSame(['status' => true], $json['response_body']);
        $this->assertSame([], $json['queued_jobs']);
    }

    public function test_the_timeline_has_the_whole_request_with_objects_and_every_queued_job(): void
    {
        $this->request(['request_id' => 'rq-time', 'occurred_at' => now()->subSeconds(2)]);
        $this->activity(['request_id' => 'rq-time', 'event_sequence' => 1]);
        $typeId = (int) QueueJobTypesModel::query()->where('key', 'notification.send')->value('id');
        $conn = DB::connection('logs_'.env('DB_DRIVER', 'sqlite'));
        $base = ['queue_job_type_id' => $typeId, 'queue' => 'default', 'channel' => 'default', 'request_id' => 'rq-time', 'queued_at' => now()->subSecond(), 'created_at' => time()];
        $conn->table('queue_job_runs')->insert($base + ['uuid' => 'live-uuid', 'status' => 'PENDING', 'event_sequence' => 2]);
        $conn->table('queue_job_logs')->insert($base + ['uuid' => 'done-uuid', 'status' => 'COMPLETED', 'event_sequence' => 3]);

        $data = $this->get_('/api/logs/timeline/rq-time')->assertOk()->json('data');

        $this->assertSame(['request_in', 'activity', 'queue', 'queue', 'response_out'], array_column($data['timeline'], 'type'));
        $this->assertSame(2, $data['summary']['queue_count']);
        $this->assertSame(['live-uuid', 'done-uuid'], array_column(array_filter($data['timeline'], fn ($e) => $e['type'] === 'queue'), 'uuid'));
        $this->assertSame(['application/json'], $data['timeline'][0]['data']['headers']['accept']);
        $this->assertSame(['status' => true], $data['timeline'][4]['data']['response_body']);
    }

    public function test_the_live_stream_needs_logs_list(): void
    {
        $middleware = Route::getRoutes()->match(Request::create('/api/logs/stream', 'GET'))->gatherMiddleware();

        $this->assertContains('permission:Logs.list', $middleware);
        $this->assertContains('auth:sanctum', $middleware);
    }
}
