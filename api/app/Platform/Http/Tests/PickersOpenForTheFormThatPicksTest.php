<?php

namespace App\Platform\Http\Tests;

use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\ModuleResolver;
use ReflectionProperty;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A form that picks another module's records says so ("picks" in its module.json): a user who may fill it in can choose
 * one without seeing that module's list, and reads only what the picker shows.
 */
class PickersOpenForTheFormThatPicksTest extends TestCase
{
    use WorksInOrganizations;

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        (new ReflectionProperty(ModuleResolver::class, 'cachedRegistry'))->setValue(null, null);
        parent::tearDown();
    }

    /** As if $key's module.json said it picks these modules' records. */
    private function picks(string $key, array $modules): void
    {
        ModuleRegistry::flush();
        $all = ModuleRegistry::all();
        $all[$key]['manifest']['picks'] = $modules;
        (new ReflectionProperty(ModuleRegistry::class, 'all'))->setValue(null, $all);
        (new ReflectionProperty(ModuleResolver::class, 'cachedRegistry'))->setValue(null, null);
    }

    public function test_a_user_who_may_edit_a_record_chooses_its_related_record_without_that_list(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $north = $this->makeBranch($org, 'Northern Zone', ['phone' => '+255700000123']);
        $editor = $this->makeCustomRole($org, 'Role editor', ['Roles.edit']);
        $user = $this->makeUserIn($org, 'viewer', [$editor]);
        $headers = $this->asUserIn($user, $org);
        $url = "/api/select/Locations?label=phone&ids[]={$north->uuid}&id[]={$north->id}";

        $this->withHeaders($headers)->getJson($url)->assertForbidden();

        $this->picks('Roles', ['Locations']);
        $answer = $this->withHeaders($headers)->getJson($url)->assertOk();
        $row = collect($answer->json('data.data'))->firstWhere('id', $north->id);
        $this->assertSame('Northern Zone', $row['label'], 'by the name the module gives it, whatever column the request names');
        $this->assertSame('Northern Zone', $answer->json('data.selected.0.label'));
        $this->assertStringNotContainsString('0000123', $answer->getContent(), 'and nothing else of the record');

        // a picker no form of theirs uses stays closed
        $this->withHeaders($headers)->getJson('/api/select/Users')->assertForbidden();
    }

    public function test_every_module_picks_only_modules_there_are(): void
    {
        foreach (ModuleRegistry::all() as $key => $module) {
            foreach ((array) ($module['manifest']['picks'] ?? []) as $picked) {
                $this->assertArrayHasKey($picked, ModuleRegistry::all(), "{$key}: picks names a module by its key ({$picked})");
            }
        }
        $this->assertNotEmpty(ModuleRegistry::all());
    }
}
