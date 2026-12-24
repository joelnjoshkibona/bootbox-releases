<?php

namespace App\Modules\Core\Approvals\RequestTypes\Tests;

class RequestTypesListServiceTest extends RequestTypesTestCase
{
    public function test_can_list_request_types(): void
    {
        $f1 = $this->createRequestTypeFixture();
        $f2 = $this->createRequestTypeFixture();
        $f3 = $this->createRequestTypeFixture();

        $response = $this->getJson('/api/request-types/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_can_filter_request_types_list_by_id(): void
    {
        $fixture = $this->createRequestTypeFixture();

        $response = $this->getJson('/api/request-types/list?'.http_build_query([
            'filters' => [
                'id' => ['operator' => 'eq', 'value' => $fixture->id],
            ],
        ]));

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSame([$fixture->uuid], collect($response->json('data.data'))->pluck('uuid')->all());
    }

    public function test_cannot_list_request_types_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/request-types/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/request-types/bulk-action', []);

        $response->assertStatus(403);
    }
}
