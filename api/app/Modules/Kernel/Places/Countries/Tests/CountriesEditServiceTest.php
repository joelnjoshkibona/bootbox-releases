<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class CountriesEditServiceTest extends CountriesTestCase
{
    public function test_can_edit_country(): void
    {
        $fixture = $this->createCountryFixture();

        $payload = [
            'iso' => 'Updated Iso '.uniqid(),
            'name' => 'Updated Name '.uniqid(),
            'nicename' => 'Updated Nicename '.uniqid(),
            'iso3' => 'Updated Iso3 '.uniqid(),
            'numcode' => 'Updated Numcode '.uniqid(),
            'phonecode' => 'Updated Phonecode '.uniqid(),
        ];

        $response = $this->putJson("/api/countries/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.iso', $payload['iso'])
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.nicename', $payload['nicename'])
            ->assertJsonPath('data.iso3', $payload['iso3'])
            ->assertJsonPath('data.numcode', $payload['numcode'])
            ->assertJsonPath('data.phonecode', $payload['phonecode'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('countries', [
            'uuid' => $fixture->uuid,
            'iso' => $payload['iso'],
            'name' => $payload['name'],
            'nicename' => $payload['nicename'],
            'iso3' => $payload['iso3'],
            'numcode' => $payload['numcode'],
            'phonecode' => $payload['phonecode'],
        ]);
    }

    public function test_cannot_edit_country_without_permission(): void
    {
        $fixture = $this->createCountryFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/countries/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
