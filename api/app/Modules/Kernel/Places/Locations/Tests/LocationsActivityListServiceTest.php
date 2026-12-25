<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;

class LocationsActivityListServiceTest extends LocationsTestCase
{
    public function test_can_view_location_activity_history(): void
    {
        $fixture = $this->createLocationFixture();

        $response = $this->getJson("/api/locations/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }

    /** History says what changed by the names the form gives the fields, in the reader's language, never the columns. */
    public function test_history_names_the_changed_fields_as_the_form_does_in_the_readers_language(): void
    {
        $location = $this->createLocationFixture();

        $this->putJson("/api/locations/{$location->uuid}/edit", [
            'name' => $location->name,
            'code' => $location->code,
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            'parent_id' => $location->parent_id,
            'status_id' => $location->status_id,
            'phone' => '+255 754 000 111',
            'district' => 'Arusha',
        ])->assertOk();

        $changed = fn (string $language) => collect($this->getJson("/api/locations/{$location->uuid}/activity", ['Accept-Language' => $language])->assertOk()->json('data'))
            ->firstWhere('action', 'update');

        $english = $changed('en');
        $this->assertEqualsCanonicalizing(['location_type_id', 'phone', 'district'], $english['changed_fields_summary']);
        $this->assertEqualsCanonicalizing(['Type', 'Phone', 'District'], $english['changed_fields_labels']);
        $this->assertEqualsCanonicalizing(['Aina', 'Simu', 'Wilaya'], $changed('sw')['changed_fields_labels']);
    }
}
