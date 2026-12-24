<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

use App\Modules\Kernel\Places\Locations\LocationsModel;

class LocationTypesDeleteCheckServiceTest extends LocationTypesTestCase
{
    public function test_delete_check_reports_blocking_relationship_when_a_dependent_record_exists(): void
    {
        $fixture = $this->createLocationTypeFixture();
        LocationsModel::factory()->create(['location_type_id' => $fixture->id]);

        $response = $this->getJson("/api/location-types/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
    }
}
