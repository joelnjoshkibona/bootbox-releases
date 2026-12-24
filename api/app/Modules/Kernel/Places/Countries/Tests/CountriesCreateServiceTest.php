<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class CountriesCreateServiceTest extends CountriesTestCase
{
    public function test_can_create_country(): void
    {
        $payload = [
            'iso' => 'Test Iso '.uniqid(),
            'name' => 'Test Name '.uniqid(),
            'nicename' => 'Test Nicename '.uniqid(),
            'iso3' => 'Test Iso3 '.uniqid(),
            'numcode' => 'Test Numcode '.uniqid(),
            'phonecode' => 'Test Phonecode '.uniqid(),
        ];

        $response = $this->postJson('/api/countries/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.iso', $payload['iso'])
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.nicename', $payload['nicename'])
            ->assertJsonPath('data.iso3', $payload['iso3'])
            ->assertJsonPath('data.numcode', $payload['numcode'])
            ->assertJsonPath('data.phonecode', $payload['phonecode'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('countries', ['iso' => $payload['iso']]);
    }

    public function test_create_country_validation_fails_with_duplicate_iso(): void
    {
        $fixture = $this->createCountryFixture();

        $payload = [
            'iso' => 'Test Iso '.uniqid(),
            'name' => 'Test Name '.uniqid(),
            'nicename' => 'Test Nicename '.uniqid(),
            'iso3' => 'Test Iso3 '.uniqid(),
            'numcode' => 'Test Numcode '.uniqid(),
            'phonecode' => 'Test Phonecode '.uniqid(),
        ];
        $payload['iso'] = $fixture->iso;

        $response = $this->postJson('/api/countries/create', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['iso']);
    }

    public function test_cannot_create_country_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/countries/create', []);

        $response->assertStatus(403);
    }
}
