<?php

namespace App\Modules\Core\Places\Wards\Tests;

use App\Modules\Core\Places\Wards\WardsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Forms\DeclaredFields;
use App\Platform\Forms\RecordFields;
use App\Platform\Modules\ModuleRegistry;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Wards adds the ward to a location's form and page through its module.json ("record_fields"), so Locations never
 * names it; switched off, a location has no ward field and a ward sent to it is not saved.
 */
class WardsLocationFieldsTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $office;

    private UsersModel $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrganization('Kilima Test');
        $this->office = $this->makeBranch($this->org, 'Arusha Office', ['code' => 'ARU-S']);
        $this->owner = $this->makeUserIn($this->org, 'owner', [], null, ['name' => 'Amina Juma']);
    }

    private function edit(array $extra)
    {
        $l = $this->office;

        return $this->withHeaders($this->asUserIn($this->owner, $this->org))->putJson("/api/locations/{$l->uuid}/edit", $extra + [
            'name' => $l->name, 'code' => $l->code, 'location_type_id' => $l->location_type_id, 'parent_id' => $l->parent_id, 'status_id' => $l->status_id,
        ]);
    }

    public function test_a_ward_decides_region_and_district_and_the_location_page_shows_it(): void
    {
        $ward = WardsModel::factory()->create(['name' => 'Kati', 'district' => 'Arusha City', 'region' => 'Arusha']);
        $this->edit(['ward_id' => $ward->id, 'district' => 'ignored'])->assertOk();

        $row = $this->office->fresh();
        $this->assertSame([$ward->id, 'Arusha', 'Arusha City'], [(int) $row->ward_id, $row->region, $row->district]);

        $view = $this->withHeaders($this->asUserIn($this->owner, $this->org))->getJson("/api/locations/{$this->office->uuid}/view")->assertOk();
        $view->assertJsonPath('data.ward', ['id' => $ward->id, 'label' => 'Kati', 'sub' => 'Arusha City, Arusha']);
    }

    public function test_a_ward_that_does_not_exist_is_refused(): void
    {
        $this->edit(['ward_id' => 999999])->assertStatus(422)->assertJsonValidationErrors('ward_id');
    }

    public function test_switched_off_a_location_has_no_ward(): void
    {
        $ward = WardsModel::factory()->create(['name' => 'Kati', 'district' => 'Arusha City', 'region' => 'Arusha']);
        config(['modules.switches.wards' => false]);
        $this->assertFalse(ModuleRegistry::isEnabled('Wards'));
        $this->assertSame([], DeclaredFields::for('Locations'));

        $this->edit(['ward_id' => $ward->id, 'district' => 'Kati Road'])->assertOk();
        $row = $this->office->fresh();
        $this->assertNull($row->ward_id, 'a ward sent anyway is not saved');
        $this->assertSame('Kati Road', $row->district, 'the district is the location\'s own field');

        $view = $this->withHeaders($this->asUserIn($this->owner, $this->org))->getJson("/api/locations/{$this->office->uuid}/view")->assertOk();
        $this->assertArrayNotHasKey('ward', $view->json('data'));
    }

    public function test_every_declared_record_fields_class_is_one(): void
    {
        foreach (ModuleRegistry::all() as $key => $module) {
            foreach ((array) ($module['manifest']['record_fields'] ?? []) as $target => $class) {
                $this->assertArrayHasKey($target, ModuleRegistry::all(), "{$key} adds fields to {$target}, which is no module");
                $this->assertTrue(is_subclass_of($class, RecordFields::class), "{$key} declares {$class}, which is not a RecordFields");
            }
        }
    }
}
