<?php

namespace App\Modules\Core\Places\Wards\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class WardsCreateServiceTest extends WardsTestCase
{
    public function test_can_create_ward(): void
    {
        $payload = [
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'district' => 'Test District '.uniqid(),
            'district_id' => 1,
            'district_code' => 'Test DistrictCode '.uniqid(),
            'region_id' => 1,
            'region_code' => 'Test RegionCode '.uniqid(),
            'region' => 'Test Region '.uniqid(),
        ];

        $response = $this->postJson('/api/wards/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.district', $payload['district'])
            ->assertJsonPath('data.district_id', $payload['district_id'])
            ->assertJsonPath('data.district_code', $payload['district_code'])
            ->assertJsonPath('data.region_id', $payload['region_id'])
            ->assertJsonPath('data.region_code', $payload['region_code'])
            ->assertJsonPath('data.region', $payload['region'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('wards', ['name' => $payload['name']]);
    }

    public function test_cannot_create_ward_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/wards/create', []);

        $response->assertStatus(403);
    }
}
