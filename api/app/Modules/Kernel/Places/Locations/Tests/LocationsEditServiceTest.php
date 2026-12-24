<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class LocationsEditServiceTest extends LocationsTestCase
{
    public function test_can_edit_location(): void
    {
        $fixture = $this->createLocationFixture();

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'code' => 'Updated Code '.uniqid(),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            'parent_id' => $this->organizationId(),
            'status_id' => StatusesModel::factory()->create()->id,
        ];

        $response = $this->putJson("/api/locations/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.location_type_id', $payload['location_type_id'])
            ->assertJsonPath('data.parent_id', $payload['parent_id'])
            // (a pre-existing DB-column/cast mismatch, not introduced by this
            // port) — the real response value is 1/0, not true/false.
            ->assertJsonPath('data.status_id', $payload['status_id'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('locations', [
            'uuid' => $fixture->uuid,
            'name' => $payload['name'],
            'code' => $payload['code'],
            'location_type_id' => $payload['location_type_id'],
            'parent_id' => $payload['parent_id'],
            'status_id' => $payload['status_id'],
        ]);
    }

    public function test_cannot_edit_location_without_permission(): void
    {
        $fixture = $this->createLocationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/locations/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
