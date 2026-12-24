<?php

namespace App\Modules\Core\Approvals\RequestTypes\Tests;

class RequestTypesDeleteServiceTest extends RequestTypesTestCase
{
    public function test_can_delete_request_type(): void
    {
        $fixture = $this->createRequestTypeFixture();

        $response = $this->deleteJson("/api/request-types/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('request_types', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_request_type_without_permission(): void
    {
        $fixture = $this->createRequestTypeFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/request-types/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
