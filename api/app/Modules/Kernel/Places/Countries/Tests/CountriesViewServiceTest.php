<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

class CountriesViewServiceTest extends CountriesTestCase
{
    public function test_can_view_country(): void
    {
        $fixture = $this->createCountryFixture();

        $response = $this->getJson("/api/countries/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.iso', $fixture->iso);
    }

    public function test_cannot_view_country_without_permission(): void
    {
        $fixture = $this->createCountryFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/countries/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
