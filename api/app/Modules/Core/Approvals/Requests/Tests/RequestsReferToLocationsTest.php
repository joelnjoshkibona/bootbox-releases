<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Places\Locations\Tests\LocationsTestCase;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\References;
use Illuminate\Support\Facades\Schema;

/**
 * Requests and request types say what they point at ("refers_to" in their module.json), so a location or a status
 * they use is not deleted, and Locations and Statuses never name them.
 */
class RequestsReferToLocationsTest extends LocationsTestCase
{
    public function test_a_location_with_a_request_cannot_be_deleted(): void
    {
        $location = $this->createLocationFixture();
        RequestsModel::factory()->create(['location_id' => $location->id]);

        $this->getJson("/api/locations/{$location->uuid}/delete/check")->assertOk()
            ->assertJsonPath('data.can_delete', false)
            ->assertJsonFragment(['name' => 'requests', 'label' => 'Requests', 'count' => 1]);
    }

    public function test_a_status_a_request_type_uses_counts_its_rows(): void
    {
        $type = RequestTypesModel::factory()->create();
        $types = array_column(References::counts('Statuses', (int) $type->status_id), 'count', 'module');

        $this->assertSame(RequestTypesModel::where('status_id', $type->status_id)->count(), $types['RequestTypes'] ?? 0);
        $this->assertGreaterThanOrEqual(1, $types['RequestTypes'] ?? 0);
    }

    public function test_switched_off_they_count_for_nothing(): void
    {
        config(['modules.switches.approvals' => false]);
        // only the approvals' own tables leave: a product's module may point at locations too
        $this->assertNotContains('requests', array_column(References::to('Locations'), 'table'));
    }

    public function test_every_declared_reference_is_a_real_column(): void
    {
        foreach (ModuleRegistry::all() as $key => $module) {
            foreach ((array) ($module['manifest']['refers_to'] ?? []) as $target => $columns) {
                $this->assertArrayHasKey($target, ModuleRegistry::all(), "{$key} refers to {$target}, which is no module");
                foreach ($columns as $table => $column) {
                    $this->assertTrue(Schema::hasColumn($table, $column), "{$key} declares {$table}.{$column}, which does not exist");
                }
            }
        }
    }
}
