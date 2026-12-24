<?php

namespace App\Modules\Core\Places\Wards\Tests;

class WardsDeleteCheckServiceTest extends WardsTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        $fixture = $this->createWardFixture();

        $response = $this->getJson("/api/wards/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
