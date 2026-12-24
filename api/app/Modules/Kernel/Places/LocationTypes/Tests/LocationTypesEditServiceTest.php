<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class LocationTypesEditServiceTest extends LocationTypesTestCase
{
    public function test_can_edit_location_type(): void
    {
        $fixture = $this->createLocationTypeFixture();

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'code' => 'Updated Code '.uniqid(),
            'color' => 'Updated Color '.uniqid(),
        ];

        $response = $this->putJson("/api/location-types/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.color', $payload['color'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('location_types', [
            'uuid' => $fixture->uuid,
            'name' => $payload['name'],
            'code' => $payload['code'],
            'color' => $payload['color'],
        ]);
    }

    public function test_cannot_edit_location_type_without_permission(): void
    {
        $fixture = $this->createLocationTypeFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/location-types/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
