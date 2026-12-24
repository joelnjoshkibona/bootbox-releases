<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

class CountriesDeleteServiceTest extends CountriesTestCase
{
    public function test_can_delete_country(): void
    {
        $fixture = $this->createCountryFixture();

        $response = $this->deleteJson("/api/countries/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('countries', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_country_without_permission(): void
    {
        $fixture = $this->createCountryFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/countries/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
