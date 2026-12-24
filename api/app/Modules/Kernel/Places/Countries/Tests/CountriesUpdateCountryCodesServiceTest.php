<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

class CountriesUpdateCountryCodesServiceTest extends CountriesTestCase
{
    public function test_cannot_invoke_the_update_country_codes_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $fixture = $this->createCountryFixture();

        $response = $this->postJson('/api/countries/'.$fixture->uuid.'/update-codes', []);

        $response->assertStatus(403);
    }
}
