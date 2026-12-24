<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

class CountriesListServiceTest extends CountriesTestCase
{
    public function test_can_list_countries(): void
    {
        $f1 = $this->createCountryFixture();
        $f2 = $this->createCountryFixture();
        $f3 = $this->createCountryFixture();

        $response = $this->getJson('/api/countries/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_countries_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/countries/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/countries/bulk-action', []);

        $response->assertStatus(403);
    }
}
