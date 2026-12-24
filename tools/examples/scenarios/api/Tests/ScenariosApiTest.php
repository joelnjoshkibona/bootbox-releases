<?php

namespace App\Modules\Custom\Work\Scenarios\Tests;

use App\Modules\Custom\Work\Scenarios\Messages\IdCardPrintedMessage;
use App\Modules\Custom\Work\Scenarios\Seeders\ScenariosSeeder;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The example product's changes to the platform's API, one test for each change the audit of what products ask for
 * found (tools/examples/scenarios.json, "api NN"): each is made from this module alone, and Kernel and Core are not
 * edited (tools/examples/check.sh fails if they are).
 */
class ScenariosApiTest extends TestCase
{
    use WorksInOrganizations;

    private function owner(): array
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');

        return [$org, $owner, $this->asUserIn($owner, $org)];
    }

    public function test_api_01_a_sign_in_method_of_its_own_ends_in_the_platforms_session(): void
    {
        config(['scenarios.example_id_url' => 'https://id.kilima.test', 'scenarios.example_id_secret' => 'shared-secret', 'app.frontend_url' => 'https://app.test']);
        [$org] = $this->owner();
        $amina = $this->makeUserIn($org, 'editor', userAttributes: ['email' => 'amina@kilima.test']);

        $this->getJson('/api/auth/methods')->assertOk()->assertJsonFragment(['key' => 'example-id', 'label' => 'Continue with the staff ID']);
        $to = (string) $this->get('/api/auth/example-id/redirect')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://id.kilima.test/authorize?state=', $to);
        parse_str((string) parse_url($to, PHP_URL_QUERY), $q);

        $back = (string) $this->get('/api/auth/example-id/callback?'.http_build_query(['state' => $q['state'], 'email' => 'amina@kilima.test', 'signature' => hash_hmac('sha256', 'amina@kilima.test', 'shared-secret')]))->headers->get('Location');
        parse_str((string) parse_url($back, PHP_URL_FRAGMENT), $fragment);
        $this->postJson('/api/auth/example-id/exchange', ['code' => $fragment['code']])->assertOk()->assertJsonPath('data.next', 'done')->assertJsonPath('data.user.id', $amina->id);

        // a forged signature is refused
        $to = (string) $this->get('/api/auth/example-id/redirect')->headers->get('Location');
        parse_str((string) parse_url($to, PHP_URL_QUERY), $q);
        $back = (string) $this->get('/api/auth/example-id/callback?'.http_build_query(['state' => $q['state'], 'email' => 'amina@kilima.test', 'signature' => 'forged']))->headers->get('Location');
        $this->assertStringEndsWith('#error=failed', $back);
    }

    public function test_api_02_its_password_rule_joins_the_platforms(): void
    {
        [, $owner, $as] = $this->owner();
        $owner->forceFill(['password' => 'Old-pass#2026'])->save();

        $this->putJson('/api/profile/password', ['current_password' => 'Old-pass#2026', 'password' => 'Main-Gate#2026', 'password_confirmation' => 'Main-Gate#2026'], $as)->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/password', ['current_password' => 'Old-pass#2026', 'password' => 'Main-Door#2026', 'password_confirmation' => 'Main-Door#2026'], $as)->assertSuccessful();
    }

    public function test_api_03_the_sign_in_code_also_goes_over_its_chat_channel(): void
    {
        config(['scenarios.chat_gateway_url' => 'https://chat.kilima.test/messages']);
        Http::fake(['chat.kilima.test/*' => Http::response(['id' => 'msg-1'])]);
        [, $owner] = $this->owner();
        $owner->forceFill(['phone' => '+255700000001'])->save();

        app(NotificationDispatchService::class)->dispatch($owner->id, 'auth.otp_sent', ['code' => '482913', 'action_type' => 'Login', 'user_name' => $owner->name, 'app_name' => 'Bootbox']);

        Http::assertSent(fn ($r) => $r->url() === 'https://chat.kilima.test/messages' && $r['to'] === '+255700000001' && str_contains($r['text'], '482913'));
        $this->assertSame('sent', NotificationsModel::query()->where('recipient_user_id', $owner->id)->where('channel', 'chat')->value('dispatch_status'));
    }

    public function test_api_04_a_sign_in_field_is_checked_by_its_login_service(): void
    {
        [$org] = $this->owner();
        $org->forceFill(['gate_code' => 'NORTH'])->save();
        $this->makeUserIn($org, 'editor', userAttributes: ['username' => 'omari', 'password' => 'Omari-pass#2026']);

        $this->postJson('/api/auth/login', ['username' => 'omari', 'password' => 'Omari-pass#2026', 'extra' => ['gate' => 'south']])->assertStatus(422)->assertJsonValidationErrors('gate');
        $this->postJson('/api/auth/login', ['username' => 'omari', 'password' => 'Omari-pass#2026', 'extra' => ['gate' => 'north']])->assertOk();
        $this->postJson('/api/auth/login', ['username' => 'omari', 'password' => 'Omari-pass#2026'])->assertOk(); // left empty, it asks nothing
    }

    public function test_api_05_a_user_field_is_saved_with_the_user_and_shown_on_their_page(): void
    {
        [$org, , $as] = $this->owner();
        $this->postJson('/api/users/invite', ['contact' => 'rehema@kilima.test', 'main_role' => 'viewer', 'locations' => [(string) $org->id], 'badge_number' => 'B-104'], $as)->assertSuccessful();

        $rehema = UsersModel::query()->where('email', 'rehema@kilima.test')->firstOrFail();
        $this->assertSame('B-104', $rehema->badge_number);
        $this->getJson("/api/users/{$rehema->uuid}/view", $as)->assertOk()->assertJsonPath('data.badge_number', 'B-104');
        $this->putJson("/api/users/{$rehema->uuid}/edit", ['name' => 'Rehema', 'username' => $rehema->username, 'status_id' => $rehema->status_id, 'badge_number' => 'B-105'], $as)->assertOk();
        $this->assertSame('B-105', $rehema->fresh()->badge_number);
    }

    public function test_api_06_the_field_is_validated_when_a_user_is_added(): void
    {
        [$org, , $as] = $this->owner();
        $this->makeUserIn($org, 'viewer', userAttributes: ['badge_number' => 'B-7']);

        $this->postJson('/api/users/invite', ['contact' => 'a@kilima.test', 'main_role' => 'viewer', 'locations' => [(string) $org->id], 'badge_number' => 'badge 9'], $as)->assertStatus(422)->assertJsonValidationErrors('badge_number');
        $this->postJson('/api/users/invite', ['contact' => 'b@kilima.test', 'main_role' => 'viewer', 'locations' => [(string) $org->id], 'badge_number' => 'B-7'], $as)->assertStatus(422)->assertJsonValidationErrors('badge_number');
    }

    public function test_api_07_a_new_user_gets_the_next_badge_number(): void
    {
        [$org, , $as] = $this->owner();
        $this->postJson('/api/users/invite', ['contact' => 'zawadi@kilima.test', 'main_role' => 'viewer', 'locations' => [(string) $org->id]], $as)->assertSuccessful();

        $zawadi = UsersModel::query()->where('email', 'zawadi@kilima.test')->firstOrFail();
        $this->assertSame('B-'.str_pad((string) $zawadi->id, 4, '0', STR_PAD_LEFT), $zawadi->badge_number);
    }

    public function test_api_08_a_user_action_of_its_own_behind_its_own_permission(): void
    {
        [$org, , $as] = $this->owner();
        $omari = $this->makeUserIn($org, 'viewer', userAttributes: ['name' => 'Omari', 'badge_number' => 'B-12']);

        $this->postJson("/api/scenarios/users/{$omari->uuid}/id-card", [], $as)->assertOk()->assertJsonPath('data.name', 'Omari')->assertJsonPath('data.badge_number', 'B-12');
        $this->postJson("/api/scenarios/users/{$omari->uuid}/id-card", [], $this->asUserIn($omari, $org))->assertForbidden();
    }

    public function test_api_09_users_sort_and_filter_by_its_field(): void
    {
        [$org, , $as] = $this->owner();
        $this->makeUserIn($org, 'viewer', userAttributes: ['name' => 'Second', 'badge_number' => 'B-2']);
        $this->makeUserIn($org, 'viewer', userAttributes: ['name' => 'First', 'badge_number' => 'B-1']);

        $names = collect($this->getJson('/api/users/list?filters[badge_number][operator]=eq&filters[badge_number][value]=B-1', $as)->assertOk()->json('data.data'))->pluck('name')->all();
        $this->assertSame(['First'], $names);
        $sorted = collect($this->getJson('/api/users/list?params[sort]=badge_number&params[order]=desc&params[per_page]=100', $as)->json('data.data'))->pluck('badge_number')->filter(fn ($b) => in_array($b, ['B-1', 'B-2'], true))->values()->all();
        $this->assertSame(['B-2', 'B-1'], $sorted);
        $this->assertContains('badge_number', collect($this->getJson('/api/users/list', $as)->json('data.filterFields'))->pluck('key')->all());
    }

    public function test_api_10_its_main_role_is_one_of_the_organizations_roles(): void
    {
        $this->assertArrayHasKey('gatekeeper', MainRoles::roles());
        [$org] = $this->owner();
        $keeper = $this->makeUserIn($org, 'gatekeeper');
        $omari = $this->makeUserIn($org, 'viewer');

        $this->postJson("/api/scenarios/users/{$omari->uuid}/id-card", [], $this->asUserIn($keeper, $org))->assertOk();
    }

    public function test_api_11_owners_and_admins_hold_its_permission(): void
    {
        [$org] = $this->owner();
        $admin = $this->makeUserIn($org, 'admin');
        $omari = $this->makeUserIn($org, 'viewer');

        $this->postJson("/api/scenarios/users/{$omari->uuid}/id-card", [], $this->asUserIn($admin, $org))->assertOk();
        $this->postJson("/api/scenarios/users/{$omari->uuid}/id-card", [], $this->asUserIn($this->makeUserIn($org, 'editor'), $org))->assertForbidden();
    }

    public function test_api_12_a_location_field_is_saved_and_shown(): void
    {
        [$org, , $as] = $this->owner();
        $branch = $this->makeBranch($org, 'Kariakoo');

        $form = $branch->only(['name', 'code', 'location_type_id', 'parent_id', 'status_id']);

        $this->putJson("/api/locations/{$branch->uuid}/edit", $form + ['gate_code' => 'north'], $as)->assertOk();
        $this->assertSame('NORTH', $branch->fresh()->gate_code);
        $this->getJson("/api/locations/{$branch->uuid}/view", $as)->assertOk()->assertJsonPath('data.gate_code', 'NORTH');
        $this->putJson("/api/locations/{$branch->uuid}/edit", $form + ['gate_code' => 'no spaces'], $as)->assertStatus(422)->assertJsonValidationErrors('gate_code');
    }

    public function test_api_13_a_location_type_every_organization_shares(): void
    {
        $this->assertTrue(LocationTypesModel::query()->withoutGlobalScopes()->whereNull('organization_id')->where('code', 'KIOSK')->exists());
    }

    public function test_api_14_code_runs_when_an_organization_is_created(): void
    {
        [, , $as] = $this->owner();
        $this->postJson('/api/organizations/create', ['name' => 'Pwani Stores', 'slug' => 'pwani-stores'], $as)->assertSuccessful();

        $pwani = CurrentOrganization::instance()->outside(fn () => LocationsModel::query()->where('name', 'Pwani Stores')->firstOrFail());
        $this->assertTrue(LocationTypesModel::query()->withoutGlobalScopes()->where('organization_id', $pwani->id)->where('code', 'GATE')->exists());
    }

    public function test_api_15_a_settings_group_of_its_own(): void
    {
        [, , $as] = $this->owner();
        $settings = $this->getJson('/api/settings/group/scenarios', $as)->assertOk()->json('data');

        $this->assertContains('scenarios_card_footer', collect($settings['settings'] ?? $settings)->pluck('key')->all());
    }

    public function test_api_16_a_delivery_channel_of_its_own(): void
    {
        config(['scenarios.chat_gateway_url' => 'https://chat.kilima.test/messages']);
        Http::fake(['chat.kilima.test/*' => Http::response(['id' => 'msg-2'], 200)]);
        // the messages are one list for the whole platform: its developer's, not an organization's Owner's
        $this->actingAs(UsersModel::query()->findOrFail(UsersModel::DEVELOPER), 'sanctum');

        $action = NotificationActionsModel::query()->where('action_key', 'scenarios.id_card_printed')->firstOrFail();
        $this->postJson('/api/notification-mappings/create', ['notification_action_id' => $action->id, 'channel' => 'chat', 'mailable_class' => IdCardPrintedMessage::class])->assertSuccessful();
        $this->postJson('/api/notification-mappings/create', ['notification_action_id' => $action->id, 'channel' => 'pigeon', 'mailable_class' => IdCardPrintedMessage::class])->assertStatus(422);
    }

    public function test_api_17_a_notification_users_follow(): void
    {
        [$org, $owner, $as] = $this->owner();
        $action = NotificationActionsModel::query()->where('action_key', 'scenarios.id_card_printed')->firstOrFail();
        $this->postJson('/api/notification-subscriptions/create', ['notification_action_id' => $action->id, 'subscriber_type' => 'user', 'subscriber_id' => $owner->id, 'channels' => ['inapp']], $as)->assertSuccessful();
        $omari = $this->makeUserIn($org, 'viewer', userAttributes: ['name' => 'Omari', 'badge_number' => 'B-31']);

        $this->postJson("/api/scenarios/users/{$omari->uuid}/id-card", [], $as)->assertOk();

        $sent = NotificationsModel::query()->where('recipient_user_id', $owner->id)->where('notification_action_id', $action->id)->firstOrFail();
        $this->assertSame("Omari's ID card (B-31) was printed.", $sent->body_text);
    }

    public function test_api_19_a_report_of_its_own(): void
    {
        [$org, , $as] = $this->owner();
        $this->makeUserIn($org, 'viewer', userAttributes: ['name' => 'Omari', 'badge_number' => 'B-44']);

        $this->assertContains('badges', collect($this->getJson('/api/reports/catalog', $as)->assertOk()->json('data.data'))->pluck('key')->all());
        $rows = $this->getJson('/api/reports/view/badges/rows', $as)->assertOk()->json('data.data');
        $this->assertContains('B-44', collect($rows)->pluck('badge_number')->all());
    }

    public function test_api_20_a_figure_on_home(): void
    {
        [$org, , $as] = $this->owner();
        $this->makeUserIn($org, 'viewer', userAttributes: ['badge_number' => 'B-50']);

        $figure = collect($this->getJson('/api/dashboard/stats', $as)->assertOk()->json('data.figures'))->firstWhere('key', 'badged_users');
        $this->assertSame(['Users with a badge', 'IdCard'], [$figure['label'], $figure['icon']]);
        $this->assertGreaterThanOrEqual(1, $figure['value']);
    }

    public function test_api_21_its_records_are_found_by_the_search(): void
    {
        $this->needsModule('Tasks');
        [$org, , $as] = $this->owner();
        $this->postJson('/api/tasks/create', ['name' => 'Check the north gate', 'location_id' => $org->id], $as)->assertCreated();

        $tasks = collect($this->getJson('/api/search?q=north+gate', $as)->assertOk()->json('data'))->firstWhere('key', 'tasks');
        $this->assertNotNull($tasks, 'Tasks is a search group');
        $this->assertContains('Check the north gate', collect($tasks['items'])->pluck('title')->all());
    }

    public function test_api_22_a_platform_menu_entry_renamed_stays_renamed(): void
    {
        $this->assertSame(['Files'], MenusModel::query()->where('module_route', 'like', 'module:Media:%')->pluck('title')->unique()->values()->all());
        $this->seed(ScenariosSeeder::class);
        $this->seed(MenusSeeder::class);
        $this->assertSame(['Files'], MenusModel::query()->where('module_route', 'like', 'module:Media:%')->pluck('title')->unique()->values()->all());
    }

    public function test_api_23_files_are_kept_on_its_own_disk(): void
    {
        Storage::fake('gate-files');
        config(['filesystems.media_disk' => 'gate-files']); // MEDIA_DISK=gate-files in the API's .env
        [, , $as] = $this->owner();

        $uuid = $this->postJson('/api/media/create', ['file' => UploadedFile::fake()->createWithContent('badge.txt', 'B-60')], $as)->assertStatus(201)->json('data.uuid');
        $media = MediaModel::query()->where('uuid', $uuid)->firstOrFail();
        $this->assertSame('gate-files', $media->disk);
        Storage::disk('gate-files')->assertExists($media->file_path);
        $this->assertSame('B-60', $this->get("/api/media/{$uuid}/download", $as)->assertOk()->streamedContent());
    }

    public function test_api_24_one_english_message_in_its_own_words(): void
    {
        [$org, , $as] = $this->owner();
        $omari = $this->makeUserIn($org, 'viewer', userAttributes: ['name' => 'Omari']);

        $this->putJson("/api/users/{$omari->uuid}/edit", ['name' => 'Omari', 'username' => $omari->username, 'status_id' => $omari->status_id], $as)
            ->assertOk()->assertJsonPath('message', 'Saved. The user sees the change when they next open the app.');
    }

    public function test_api_25_a_field_left_out_of_a_users_page(): void
    {
        [$org, , $as] = $this->owner();
        $omari = $this->makeUserIn($org, 'viewer');

        $this->assertArrayNotHasKey('password_set_at', $this->getJson("/api/users/{$omari->uuid}/view", $as)->assertOk()->json('data'));
    }

    public function test_api_26_a_limit_on_a_platform_route(): void
    {
        [, , $as] = $this->owner();
        foreach (range(1, 3) as $n) {
            $this->get('/api/users/list/export', $as)->assertOk();
        }
        $this->get('/api/users/list/export', $as)->assertStatus(429);
    }

    public function test_api_27_its_column_on_a_platform_table_is_in_the_records_history(): void
    {
        [$org, , $as] = $this->owner();
        $omari = $this->makeUserIn($org, 'viewer', userAttributes: ['badge_number' => 'B-70']);

        $this->putJson("/api/users/{$omari->uuid}/edit", ['name' => $omari->name, 'username' => $omari->username, 'status_id' => $omari->status_id, 'badge_number' => 'B-71'], $as)->assertOk();
        $update = collect($this->getJson("/api/users/{$omari->uuid}/activity", $as)->assertOk()->json('data'))->firstWhere('action', 'update');
        $this->assertContains('badge_number', $update['changed_fields_summary']);
    }

    public function test_web_09_its_permission_is_on_the_role_page_under_its_module(): void
    {
        [, , $as] = $this->owner();
        $mine = collect($this->getJson('/api/roles/catalog', $as)->assertOk()->json('data.permissions'))->firstWhere('name', 'Scenarios.printIdCard');

        $this->assertSame('Scenarios', $mine['module'] ?? null);
    }

    public function test_web_12_its_notification_shows_with_its_own_icon_and_opens_the_users_page(): void
    {
        [$org, $owner, $as] = $this->owner();
        $action = NotificationActionsModel::query()->where('action_key', 'scenarios.id_card_printed')->firstOrFail();
        $this->postJson('/api/notification-subscriptions/create', ['notification_action_id' => $action->id, 'subscriber_type' => 'user', 'subscriber_id' => $owner->id, 'channels' => ['inapp']], $as)->assertSuccessful();
        $omari = $this->makeUserIn($org, 'viewer', userAttributes: ['badge_number' => 'B-90']);
        $this->postJson("/api/scenarios/users/{$omari->uuid}/id-card", [], $as)->assertOk();

        $row = $this->getJson('/api/my-notifications', $as)->assertOk()->json('data.0');
        $this->assertSame(['IdCard', "users/{$omari->uuid}"], [$row['icon'], $row['url']]); // the web puts the organization in front
    }
}
