<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RequestItemsEditServiceTest extends RequestItemsTestCase
{
    public function test_can_edit_request_item(): void
    {
        $fixture = $this->createRequestItemFixture();

        $payload = [
            'request_id' => RequestsModel::factory()->create()->id,
            'item_id' => null,
            'description' => 'Updated Description '.uniqid(),
            'quantity' => 1,
            'amount' => 1,
        ];

        $response = $this->putJson("/api/request-items/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.request_id', $payload['request_id'])
            ->assertJsonPath('data.item_id', $payload['item_id'])
            ->assertJsonPath('data.description', $payload['description'])
            ->assertJsonPath('data.quantity', number_format((float) $payload['quantity'], 2, '.', ''))
            ->assertJsonPath('data.amount', number_format((float) $payload['amount'], 2, '.', ''))
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('request_items', [
            'uuid' => $fixture->uuid,
            'request_id' => $payload['request_id'],
            'item_id' => $payload['item_id'],
            'description' => $payload['description'],
            'quantity' => $payload['quantity'],
            'amount' => $payload['amount'],
        ]);
    }

    public function test_cannot_edit_request_item_without_permission(): void
    {
        $fixture = $this->createRequestItemFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/request-items/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
