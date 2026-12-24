<?php

namespace App\Modules\Kernel\System\Logs\Tests;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Logs\Middlewares\RequestLoggingMiddleware;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * the logs, the queue and the scheduled tasks are the whole server's, so they are platform tools like Menu
 * Management: no organization role holds them, whatever its row says, and only the developer account reads them.
 */
class PlatformMonitoringAccessTest extends TestCase
{
    use WorksInOrganizations;

    private const ENDPOINTS = ['/api/logs/activity/list', '/api/logs/errors/list', '/api/logs/requests/list', '/api/logs/stream',
        '/api/queue-manager/runs', '/api/queue-manager/stats', '/api/scheduled-tasks/runs', '/api/scheduled-tasks/upcoming'];

    public function test_an_owner_and_an_admin_are_refused_every_monitoring_endpoint(): void
    {
        $org = $this->makeOrganization('Mlimani');
        foreach (['owner', 'admin'] as $role) {
            $headers = $this->asMember($this->makeMember($org, $role), $org);
            foreach (self::ENDPOINTS as $url) {
                $this->getJson($url, $headers)->assertForbidden();
            }
            $this->postJson('/api/queue-manager/runs/00000000-0000-4000-8000-000000000001/retry', [], $headers)->assertForbidden();
        }
    }

    public function test_a_role_row_or_direct_grant_that_still_holds_them_grants_nothing(): void
    {
        $org = $this->makeOrganization('Kaskazini');
        $owner = $this->makeMember($org, 'owner');
        // As a role saved before the monitoring screens became platform-only would: the shared Owner row and a direct grant carry Logs.list.
        CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->whereKey(MainRoles::idFor('owner'))
            ->update(['permissions' => json_encode(array_merge(MainRoles::permissionNames('*'), ['Logs.list', 'QueueManager.list']))]));
        UserLocationsModel::withoutGlobalScopes()->where('user_id', $owner->id)->update(['granted_permissions' => json_encode(['ScheduledTasks.list'])]);
        app(EffectivePermissionService::class)->bump();

        $headers = $this->asMember($owner, $org);
        $this->getJson('/api/logs/errors/list', $headers)->assertForbidden();
        $this->getJson('/api/queue-manager/runs', $headers)->assertForbidden();
        $this->getJson('/api/scheduled-tasks/runs', $headers)->assertForbidden();
        $this->getJson('/api/locations/list', $headers)->assertOk();
    }

    public function test_reseeding_strips_them_from_organization_roles_and_grants_but_not_the_developer_role(): void
    {
        $org = $this->makeOrganization('Kaskazini');
        $owner = $this->makeMember($org, 'owner');
        $custom = $this->makeCustomRole($org, 'Ops', ['Notifications.list']);
        CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->whereKey($custom->id)->update(['permissions' => json_encode(['Notifications.list', 'Logs.view'])]));
        UserLocationsModel::withoutGlobalScopes()->where('user_id', $owner->id)->update(['granted_permissions' => json_encode(['Reports.list', 'QueueManager.create'])]);

        MainRoles::syncPermissions();

        $permissions = fn ($id) => CurrentOrganization::instance()->outside(fn () => (array) RolesModel::withoutGlobalScopes()->find($id)->permissions);
        $this->assertSame(['Notifications.list'], $permissions($custom->id));
        foreach (['owner', 'admin'] as $key) {
            $this->assertEmpty(array_filter($permissions(MainRoles::idFor($key)), fn ($name) => MainRoles::isPlatformOnly($name)));
        }
        $this->assertContains('Logs.list', $permissions(RolesModel::DEVELOPER));
        $this->assertContains('ScheduledTasks.list', $permissions(RolesModel::DEVELOPER));
        $this->assertSame(['Reports.list'], UserLocationsModel::withoutGlobalScopes()->where('user_id', $owner->id)->value('granted_permissions'));
    }

    public function test_the_developer_account_reads_them_in_its_own_organization(): void
    {
        $developer = UsersModel::find(UsersModel::DEVELOPER);
        $home = CurrentOrganization::instance()->outside(fn () => LocationsModel::withoutGlobalScopes()->find(
            UserLocationsModel::withoutGlobalScopes()->where('user_id', $developer->id)->where('is_primary', true)->value('location_id')
        ));
        $headers = $this->asMember($developer, $home);

        foreach (['/api/logs/errors/list', '/api/queue-manager/runs', '/api/scheduled-tasks/runs', '/api/scheduled-tasks/upcoming'] as $url) {
            $this->getJson($url, $headers)->assertOk();
        }
    }

    public function test_an_owner_does_not_see_the_monitoring_menu_items(): void
    {
        $org = $this->makeOrganization('Mlimani');
        $leaves = collect($this->getJson('/api/menus/mine', $this->asMember($this->makeMember($org, 'owner'), $org))->assertOk()->json('data'))
            ->flatMap(fn ($menu) => array_merge([$menu], $menu['children'] ?? []))
            ->whereIn('permission', ['Logs.list', 'QueueManager.list', 'ScheduledTasks.list']);

        $this->assertNotEmpty($leaves);
        $this->assertTrue($leaves->every(fn ($leaf) => $leaf['visible'] === false));
    }

    public function test_the_role_picker_does_not_offer_them_and_a_role_cannot_be_given_them(): void
    {
        $org = $this->makeOrganization('Mlimani');
        $headers = $this->asMember($this->makeMember($org, 'owner'), $org);

        $this->postJson('/api/roles/create', ['name' => 'Ops', 'permissions' => ['Notifications.list', 'Logs.list']], $headers)
            ->assertStatus(422)->assertJsonValidationErrors('permissions.1');
    }

    public function test_the_error_log_hides_tokens_cookies_passwords_and_codes(): void
    {
        $request = Request::create('/api/public/x/verify?invite=secret-invite', 'POST', ['email' => 'a@b.co', 'code' => '123456', 'new_password' => 'hunter2'],
            [], [], ['HTTP_AUTHORIZATION' => 'Bearer secret-token', 'HTTP_COOKIE' => 'session=secret-cookie', 'HTTP_X_ORGANIZATION' => 'mlimani']);
        $logs = app(RequestLoggingMiddleware::class);

        $headers = $logs->redact($request->headers->all());
        $body = $logs->redact($request->all());

        $this->assertSame('[REDACTED]', $headers['authorization']);
        $this->assertSame('[REDACTED]', $headers['cookie']);
        $this->assertSame(['mlimani'], $headers['x-organization']);
        $this->assertSame('[REDACTED]', $body['code']);
        $this->assertSame('[REDACTED]', $body['new_password']);
        $this->assertSame('a@b.co', $body['email']);
        $this->assertStringNotContainsString('secret-invite', $logs->loggedUrl($request));
    }

    public function test_the_migration_redacts_error_logs_written_before(): void
    {
        // As the handler stored them before it redacted secrets: the context JSON-encoded, then encoded again by the model's array cast.
        $id = ErrorLogsModel::create(['request_id' => 'r1', 'module' => 'System', 'action' => 'GlobalHandler', 'message' => 'boom', 'stack_trace' => '-',
            'context' => json_encode(['url' => 'https://x/api/a?invite=secret-invite', 'headers' => ['authorization' => ['Bearer secret-token'], 'accept' => ['application/json']],
                'query' => ['invite' => 'secret-invite'], 'body' => ['code' => '123456', 'email' => 'a@b.co']])])->id;

        (require base_path('app/Modules/Kernel/System/Logs/Migrations/Logs/2026_10_13_000002_redact_error_log_context.php'))->up();

        $context = ErrorLogsModel::find($id)->context;
        $this->assertIsArray($context);
        $this->assertStringNotContainsString('secret', json_encode($context));
        $this->assertSame(['application/json'], $context['headers']['accept']);
        $this->assertSame('a@b.co', $context['body']['email']);
        $this->assertSame('https://x/api/a', $context['url']);
    }

    public function test_an_exception_in_a_request_is_logged_once_encoded_and_redacted(): void
    {
        Route::post('/api/__boom', fn () => throw new RuntimeException('boom'));

        $this->postJson('/api/__boom?invite=secret-invite', ['code' => '123456', 'email' => 'a@b.co'], ['Authorization' => 'Bearer secret-token', 'Cookie' => 'session=secret-cookie'])
            ->assertStatus(500);

        $context = ErrorLogsModel::query()->where('message', 'boom')->latest('id')->firstOrFail()->context;
        $this->assertIsArray($context);
        $this->assertStringNotContainsString('secret', json_encode($context));
        $this->assertSame('a@b.co', $context['body']['email']);
        $this->assertSame(RuntimeException::class, $context['exception_class']);
    }
}
