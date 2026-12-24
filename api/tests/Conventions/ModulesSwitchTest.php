<?php

namespace Tests\Conventions;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Content\Menus\Services\MenusMineService;
use App\Modules\Kernel\System\ScheduledTasks\Services\AppScheduleDefinition;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\Search\GlobalSearchService;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The optional core modules (config/modules.php): Approvals (off by default), Reports, Announcements and Phone
 * releases. Switched off, a module leaves the menu, the search, the schedule and every list of enabled modules; its
 * tables stay.
 */
class ModulesSwitchTest extends TestCase
{
    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    private function switch(string $name, bool $on): void
    {
        config(["modules.switches.{$name}" => $on]);
        ModuleRegistry::flush();
    }

    public function test_the_optional_modules_and_their_defaults(): void
    {
        $switches = collect(ModuleRegistry::all())->mapWithKeys(fn ($m, $k) => [$k => $m['manifest']['switch'] ?? null])->filter()->all();
        $this->assertEqualsCanonicalizing(['RequestTypes', 'RequestTypeSteps', 'Requests', 'RequestItems', 'RequestApprovals', 'ApprovalDelegations', 'Reports', 'Imports', 'Announcements', 'PhoneReleases', 'PhoneReleaseChangelogEntries',
            'ActingAs', 'Calendar', 'Dashboard', 'UserInvitations', 'ApiKeys', 'Sync', 'ViewAs', 'Wards'], array_keys($switches));
        // every Core module is a feature with a switch; Kernel modules have none
        foreach (ModuleRegistry::all() as $key => $module) {
            $this->assertSame($module['tier'] === 'Core', isset($switches[$key]), "{$key} ({$module['tier']}) ".($module['tier'] === 'Core' ? 'has a switch' : 'has no switch'));
        }

        $defaults = require base_path('config/modules.php');
        // put back what this run had (a run with every feature off must stay off for the tests after this one)
        $before = [getenv('MODULE_APPROVALS'), $_ENV['MODULE_APPROVALS'] ?? null, $_SERVER['MODULE_APPROVALS'] ?? null];
        putenv('MODULE_APPROVALS');
        unset($_ENV['MODULE_APPROVALS'], $_SERVER['MODULE_APPROVALS']);
        try {
            $this->assertFalse((require base_path('config/modules.php'))['switches']['approvals'], 'Approvals is off until a product turns it on');
        } finally {
            [$env, $e, $srv] = $before;
            $env === false ? putenv('MODULE_APPROVALS') : putenv("MODULE_APPROVALS={$env}");
            foreach (['_ENV' => $e, '_SERVER' => $srv] as $bag => $value) {
                if ($value === null) {
                    unset($GLOBALS[$bag]['MODULE_APPROVALS']);
                } else {
                    $GLOBALS[$bag]['MODULE_APPROVALS'] = $value;
                }
            }
        }
        // the default each switch has when a product's .env says nothing (read from the file, whatever this run's .env says)
        preg_match_all("/'(\\w+)' => \\(bool\\) env\\('MODULE_\\w+', (true|false)\\)/", file_get_contents(base_path('config/modules.php')), $m, PREG_SET_ORDER);
        $default = array_column($m, 2, 1);
        foreach (['reports', 'announcements', 'phone_releases', 'calendar', 'dashboard', 'invitations', 'api_keys', 'offline', 'view_as'] as $on) {
            $this->assertSame('true', $default[$on] ?? null, "{$on} is on until a product turns it off");
        }
        // one country's wards are useful to few products
        foreach (['approvals', 'wards'] as $off) {
            $this->assertSame('false', $default[$off] ?? null, "{$off} is off until a product turns it on");
        }
    }

    public function test_approvals_switched_off_leave_the_menu_search_and_schedule_but_keep_their_tables(): void
    {
        $this->needsModule('Requests');
        $this->assertTrue(ModuleRegistry::isEnabled('Requests'));
        $this->switch('approvals', false);

        foreach (['RequestTypes', 'Requests', 'ApprovalDelegations'] as $key) {
            $this->assertFalse(ModuleRegistry::isEnabled($key), $key);
        }
        $this->assertArrayNotHasKey('Requests', app(GlobalSearchService::class)->searchable());
        $this->assertNotContains('approvals:notify', array_column(AppScheduleDefinition::entries(), 'command'));

        $tree = app(MenusMineService::class)->build(PermissionsModel::query()->pluck('name')->all());
        $visible = collect($tree)->where('visible', true)->pluck('title')->all();
        $this->assertNotContains('Approvals', $visible);
        $this->assertContains('Users and access', $visible);
        $this->assertNotContains('Approval workflows', collect($tree)->flatMap(fn ($n) => $n['children'])->where('visible', true)->pluck('title')->all());

        $this->assertTrue(Schema::hasTable('requests'), 'a switched-off module keeps its tables');
    }

    public function test_each_newer_feature_switches_off_and_the_profile_says_so(): void
    {
        $modules = ['calendar' => ['Calendar'], 'dashboard' => ['Dashboard'], 'invitations' => ['UserInvitations'], 'api_keys' => ['ApiKeys'], 'offline' => ['Sync'], 'view_as' => ['ViewAs'], 'approvals' => ['ActingAs']];
        foreach ($modules as $switch => $keys) {
            $this->switch($switch, false);
            foreach ($keys as $key) {
                $this->assertFalse(ModuleRegistry::isEnabled($key), "{$key} follows {$switch}");
            }
            $links = collect(app(MenusMineService::class)->build(PermissionsModel::query()->pluck('name')->all()))
                ->flatMap(fn ($n) => [$n, ...$n['children']])->where('visible', true)->pluck('title')->all();
            $this->assertNotContains(ucfirst($switch), $links, "{$switch}'s menu link goes");
            $this->switch($switch, true);
            foreach ($keys as $key) {
                $this->assertTrue(ModuleRegistry::isEnabled($key), "{$key} back on");
            }
        }
    }

    public function test_reports_announcements_and_phone_releases_switch_off_the_same_way(): void
    {
        foreach (['reports' => 'Reports', 'announcements' => 'Announcements', 'phone_releases' => 'PhoneReleases'] as $switch => $key) {
            $this->switch($switch, false);
            $this->assertFalse(ModuleRegistry::isEnabled($key), $key);
            $links = collect(app(MenusMineService::class)->build(PermissionsModel::query()->pluck('name')->all()))
                ->flatMap(fn ($n) => [$n, ...$n['children']])->where('visible', true)->pluck('route')->all();
            $this->assertNotContains(str_replace('_', '-', $switch === 'phone_releases' ? 'phone-releases' : $switch), $links);
            $this->switch($switch, true);
        }
    }
}
