<?php

namespace App\Modules\Core\Places\Wards\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class WardsEditServiceTest extends WardsTestCase
{
    public function test_can_edit_ward(): void
    {
        $fixture = $this->createWardFixture();

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'code' => 'Updated Code '.uniqid(),
            'district' => 'Updated District '.uniqid(),
            'district_id' => 1,
            'district_code' => 'Updated DistrictCode '.uniqid(),
            'region_id' => 1,
            'region_code' => 'Updated RegionCode '.uniqid(),
            'region' => 'Updated Region '.uniqid(),
        ];

        $response = $this->putJson("/api/wards/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.district', $payload['district'])
            ->assertJsonPath('data.district_id', $payload['district_id'])
            ->assertJsonPath('data.district_code', $payload['district_code'])
            ->assertJsonPath('data.region_id', $payload['region_id'])
            ->assertJsonPath('data.region_code', $payload['region_code'])
            ->assertJsonPath('data.region', $payload['region'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('wards', [
            'uuid' => $fixture->uuid,
            'name' => $payload['name'],
            'code' => $payload['code'],
            'district' => $payload['district'],
            'district_id' => $payload['district_id'],
            'district_code' => $payload['district_code'],
            'region_id' => $payload['region_id'],
            'region_code' => $payload['region_code'],
            'region' => $payload['region'],
        ]);
    }

    public function test_cannot_edit_ward_without_permission(): void
    {
        $fixture = $this->createWardFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/wards/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
