<?php

namespace App\Platform\Http\Tests;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\ModuleSelects;
use App\Platform\Http\SelectController;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\ModuleResolver;
use Laravel\Sanctum\Sanctum;
use ReflectionProperty;
use RuntimeException;
use Tests\Support\ModuleSelectProbe\LocationsProbeSelect;
use Tests\TestCase;

/**
 * A module supplies its own picker query (module.json "select" → a ModuleSelect) when its records have no `name`
 * column: the picker, the current choices' labels and SelectController::labels() (what a view returns for a foreign
 * key, which a RecordLink shows) all use it, and a product never edits SelectController or SelectTrait.
 */
class ModuleSelectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        (new ReflectionProperty(ModuleResolver::class, 'cachedRegistry'))->setValue(null, null);
        parent::tearDown();
    }

    /** Declares "select" on a module's manifest for this test only (as if its module.json said so). */
    private function declare(string $key, ?string $select): void
    {
        ModuleRegistry::flush();
        $all = ModuleRegistry::all();
        $all[$key]['manifest']['select'] = $select;
        (new ReflectionProperty(ModuleRegistry::class, 'all'))->setValue(null, $all);
        (new ReflectionProperty(ModuleResolver::class, 'cachedRegistry'))->setValue(null, null);
    }

    public function test_a_module_labels_its_records_through_its_own_query(): void
    {
        $this->declare('Locations', '\\'.LocationsProbeSelect::class);
        $row = LocationsModel::query()->with('locationType')->orderBy('id')->firstOrFail();

        $page = $this->getJson('/api/select/Locations?per_page=100')->assertOk()->json('data.data');
        $option = collect($page)->firstWhere('id', $row->id);
        $this->assertSame($row->code, $option['label'], 'the label the module chose, not the name column');
        $this->assertSame($row->locationType->name, $option['sub'], 'the query\'s own second line is kept');

        $found = $this->getJson('/api/select/Locations?per_page=100&search='.urlencode($row->code))->assertOk()->json('data.data');
        $this->assertContains($row->id, array_column($found, 'id'));

        $selected = $this->getJson("/api/select/Locations?per_page=1&ids[]={$row->uuid}")->assertOk()->json('data.selected');
        $this->assertSame([$row->code], array_column($selected, 'label'));
    }

    public function test_labels_name_related_records_as_the_picker_does(): void
    {
        $this->declare('Locations', '\\'.LocationsProbeSelect::class);
        $row = LocationsModel::query()->orderBy('id')->firstOrFail();

        $labels = SelectController::labels('Locations', [$row->id, 999999]);
        $this->assertSame([$row->id], array_keys($labels));
        $this->assertSame($row->code, $labels[$row->id]['label']);
        $this->assertSame($row->code, SelectController::labels('Locations', [$row->uuid])[$row->id]['label'], 'by uuid too');
        $this->assertSame([], SelectController::labels('NotAModule', [1]));

        // Without a declaration a module with a `name` column is named by it.
        $this->declare('Locations', null);
        $this->assertSame($row->name, SelectController::labels('Locations', [$row->id])[$row->id]['label']);
    }

    public function test_a_declared_class_that_is_not_a_module_select_fails_loudly(): void
    {
        $this->declare('Locations', 'NoSuchSelect');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must be a class implementing');
        ModuleSelects::classOf('Locations');
    }

    public function test_requests_use_their_own_module_select(): void
    {
        $this->needsModule('Requests');
        $this->assertSame(SelectController::MODULE_SELECT.'Requests', SelectController::resolveFormatMethod('Requests', 'Requests'));
        $this->getJson('/api/select/Requests?per_page=5&search=RQ')->assertOk();
    }
}
