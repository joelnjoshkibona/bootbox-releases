<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\RequestsModel;

class RequestsListServiceTest extends RequestsTestCase
{
    public function test_can_list_requests(): void
    {
        $f1 = $this->createRequestFixture();
        $f2 = $this->createRequestFixture();
        $f3 = $this->createRequestFixture();

        $response = $this->getJson('/api/requests/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_can_filter_requests_list_by_status(): void
    {
        $fixture = $this->createRequestFixture(['status' => RequestsModel::STATUS_REJECTED]);
        $other = $this->createRequestFixture(['status' => RequestsModel::STATUS_CANCELED]);

        $response = $this->getJson('/api/requests/list?'.http_build_query([
            'filters' => [
                'status' => ['operator' => 'in', 'value' => [RequestsModel::STATUS_REJECTED]],
            ],
        ]));

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $values = collect($response->json('data.data'))->pluck('uuid');
        $this->assertTrue($values->contains($fixture->uuid));
        $this->assertFalse($values->contains($other->uuid));
    }

    public function test_cannot_list_requests_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/requests/list');

        $response->assertStatus(403);
    }

    public function test_requests_have_no_raw_write_routes(): void
    {
        // requests come only from gated actions; decisions only through act / complete-step.
        $fixture = $this->createRequestFixture();

        $this->postJson('/api/requests/create', [])->assertNotFound();
        $this->postJson('/api/requests/bulk-action', [])->assertNotFound();
        $this->putJson("/api/requests/{$fixture->uuid}/edit", [])->assertNotFound();
        $this->deleteJson("/api/requests/{$fixture->uuid}/delete")->assertNotFound();
        $this->getJson("/api/requests/{$fixture->uuid}/request-approvals/list")->assertNotFound();
        $this->getJson('/api/request-approvals/list')->assertNotFound();
        $this->postJson('/api/request-approvals/create', [])->assertNotFound();
        $this->getJson("/api/request-types/{$fixture->requestType->uuid}/requests/list")->assertNotFound();
    }
}
