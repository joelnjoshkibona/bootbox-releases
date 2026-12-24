<?php

namespace App\Modules\Kernel\System\Settings\Tests;

use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\Traits\HasHistory;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Four backend paths hand secret material to any holder of an ordinary read
 * permission: Settings.list holders receive the stored value of every
 * password-typed setting and the live env() value of env-backed ones; every
 * model update writes the UNMASKED original row (bcrypt hashes, OTP codes)
 * into activity_logs.old_data, readable with Logs.view. This proves both
 * are closed: a password-typed setting is write-only over the API (masked
 * value/resolved_value, a has_value flag instead), a blank group-save never
 * clears it, an env-backed setting resolves through config() (SettingsModel::
 * ENV_CONFIG_MAP) instead of a raw env() call that returns null the moment
 * config:cache runs, and every activity-history snapshot goes through the
 * model's own toArray() (respecting $hidden and this masking override)
 * instead of the raw, unmasked getOriginal().
 *
 * @see SettingsModel::envFallback()
 * @see SettingsModel::toArray()
 * @see HasHistory
 */
class SettingsSecretExposureTest extends TestCase
{
    private SettingsModel $secret;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $this->secret = SettingsModel::create([
            'key' => 'plan036_smtp_password',
            'group' => 'mail',
            'label' => 'Plan036 SMTP Password',
            'type' => 'password',
            'is_env_backed' => false,
            'value' => 'plan036-secret-value',
            'created_by_id' => UsersModel::DEVELOPER,
        ])->fresh();
        SettingsModel::bustCache();
    }

    public function test_groups_endpoint_never_exposes_a_password_setting_value(): void
    {
        $response = $this->getJson('/api/settings/groups');

        $response->assertStatus(200);
        $this->assertStringNotContainsString('plan036-secret-value', $response->getContent());

        $row = collect($response->json('data.groups'))
            ->firstWhere('group', 'mail')['settings'];
        $row = collect($row)->firstWhere('key', 'plan036_smtp_password');

        $this->assertNull($row['value']);
        $this->assertNull($row['resolved_value']);
        $this->assertTrue($row['has_value']);
    }

    public function test_list_and_view_endpoints_never_expose_a_password_setting_value(): void
    {
        $list = $this->getJson('/api/settings/list?filters[key][operator]=eq&filters[key][value]=plan036_smtp_password');
        $list->assertStatus(200);
        $this->assertStringNotContainsString('plan036-secret-value', $list->getContent());

        $view = $this->getJson("/api/settings/{$this->secret->uuid}/view");
        $view->assertStatus(200);
        $this->assertStringNotContainsString('plan036-secret-value', $view->getContent());
    }

    public function test_a_blank_group_save_does_not_clear_a_password_setting(): void
    {
        $response = $this->putJson('/api/settings/group/mail', [
            'settings' => ['plan036_smtp_password' => ''],
        ]);

        $response->assertStatus(200);
        $this->assertSame(
            'plan036-secret-value',
            SettingsModel::where('key', 'plan036_smtp_password')->value('value')
        );
    }

    public function test_env_backed_settings_resolve_through_config(): void
    {
        config(['app.name' => 'Plan036 Configured']);
        SettingsModel::bustCache();

        $this->assertSame('Plan036 Configured', SettingsModel::getSetting('app_name'));
    }

    public function test_a_password_setting_update_leaves_no_secret_in_the_activity_log(): void
    {
        $response = $this->putJson('/api/settings/group/mail', [
            'settings' => ['plan036_smtp_password' => 'plan036-rotated-value'],
        ]);
        $response->assertStatus(200);

        $log = ActivityLogsModel::where('module', class_basename(SettingsModel::class))
            ->where('action', 'update')
            ->latest('id')
            ->first();

        $this->assertNotNull($log, 'Expected an activity_logs row for this update.');
        $this->assertStringNotContainsString('plan036-secret-value', (string) $log->old_data);
        $this->assertStringNotContainsString('plan036-rotated-value', (string) $log->new_data);
        $this->assertStringNotContainsString('plan036-secret-value', (string) $log->new_data);
        $this->assertStringNotContainsString('plan036-rotated-value', (string) $log->old_data);

        $view = $this->getJson("/api/logs/activity/{$log->uuid}/view");
        $view->assertStatus(200);
        $this->assertStringNotContainsString('plan036-secret-value', $view->getContent());
        $this->assertStringNotContainsString('plan036-rotated-value', $view->getContent());
    }

    public function test_a_user_update_leaves_no_password_key_in_the_activity_log(): void
    {
        UsersModel::find(UsersModel::DEVELOPER)->update(['name' => 'Plan036 Renamed']);

        $log = ActivityLogsModel::where('module', class_basename(UsersModel::class))
            ->where('action', 'update')
            ->latest('id')
            ->first();

        $this->assertNotNull($log, 'Expected an activity_logs row for this update.');

        $oldData = json_decode((string) $log->old_data, true);
        $this->assertIsArray($oldData);
        $this->assertArrayNotHasKey('password', $oldData);
    }
}
