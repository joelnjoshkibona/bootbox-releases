<?php

namespace App\Modules\Kernel\Places\Countries\Tests;

class CountriesDeleteCheckServiceTest extends CountriesTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        $fixture = $this->createCountryFixture();

        $response = $this->getJson("/api/countries/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
