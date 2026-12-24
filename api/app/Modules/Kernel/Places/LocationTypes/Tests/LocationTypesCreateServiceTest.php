<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class LocationTypesCreateServiceTest extends LocationTypesTestCase
{
    public function test_can_create_location_type(): void
    {
        $payload = [
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'color' => 'Test Color '.uniqid(),
        ];

        $response = $this->postJson('/api/location-types/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.color', $payload['color'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('location_types', ['name' => $payload['name']]);
    }

    public function test_create_location_type_validation_fails_with_duplicate_name(): void
    {
        $fixture = $this->createLocationTypeFixture();

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'color' => 'Test Color '.uniqid(),
        ];
        $payload['name'] = $fixture->name;

        $response = $this->postJson('/api/location-types/create', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_cannot_create_location_type_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/location-types/create', []);

        $response->assertStatus(403);
    }
}
