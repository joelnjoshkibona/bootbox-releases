<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

class RequestTypeStepsListServiceTest extends RequestTypeStepsTestCase
{
    public function test_can_list_request_type_steps(): void
    {
        $f1 = $this->createRequestTypeStepFixture();
        $f2 = $this->createRequestTypeStepFixture();
        $f3 = $this->createRequestTypeStepFixture();

        $response = $this->getJson('/api/request-type-steps/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_request_type_steps_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/request-type-steps/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/request-type-steps/bulk-action', []);

        $response->assertStatus(403);
    }
}
