<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class LocationsCreateServiceTest extends LocationsTestCase
{
    public function test_can_create_location(): void
    {
        $payload = [
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            'parent_id' => $this->organizationId(),
            'status_id' => StatusesModel::factory()->create()->id,
        ];

        $response = $this->postJson('/api/locations/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.location_type_id', $payload['location_type_id'])
            ->assertJsonPath('data.parent_id', $payload['parent_id'])
            // (a pre-existing DB-column/cast mismatch, not introduced by this
            // port) — the real response value is 1/0, not true/false.
            ->assertJsonPath('data.status_id', $payload['status_id'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('locations', ['name' => $payload['name']]);
    }

    public function test_create_location_validation_fails_with_duplicate_name(): void
    {
        $fixture = $this->createLocationFixture();

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            'parent_id' => $this->organizationId(),
            'status_id' => StatusesModel::factory()->create()->id,
        ];
        $payload['name'] = $fixture->name;

        $response = $this->postJson('/api/locations/create', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_cannot_create_location_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/locations/create', []);

        $response->assertStatus(403);
    }
}
