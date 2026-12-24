<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

class CountriesActivityListServiceTest extends CountriesTestCase
{
    public function test_can_view_country_activity_history(): void
    {
        $fixture = $this->createCountryFixture();

        $response = $this->getJson("/api/countries/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
