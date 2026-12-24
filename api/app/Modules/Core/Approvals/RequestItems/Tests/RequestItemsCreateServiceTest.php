<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RequestItemsCreateServiceTest extends RequestItemsTestCase
{
    public function test_can_create_request_item(): void
    {
        $payload = [
            'request_id' => RequestsModel::factory()->create()->id,
            'item_id' => null,
            'description' => 'Test Description '.uniqid(),
            'quantity' => 1,
            'amount' => 1,
        ];

        $response = $this->postJson('/api/request-items/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.request_id', $payload['request_id'])
            ->assertJsonPath('data.item_id', $payload['item_id'])
            ->assertJsonPath('data.description', $payload['description'])
            ->assertJsonPath('data.quantity', number_format((float) $payload['quantity'], 2, '.', ''))
            ->assertJsonPath('data.amount', number_format((float) $payload['amount'], 2, '.', ''))
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('request_items', ['request_id' => $payload['request_id']]);
    }

    public function test_can_create_and_view_request_item_with_decimal_precision_intact(): void
    {
        $payload = [
            'request_id' => RequestsModel::factory()->create()->id,
            'item_id' => null,
            'description' => 'Test Description '.uniqid(),
            'quantity' => 1,
            'amount' => 1,
        ];
        $payload['quantity'] = '1.55';

        $response = $this->postJson('/api/request-items/create', $payload);
        $response->assertStatus(201);

        $uuid = $response->json('data.uuid');
        $view = $this->getJson("/api/request-items/{$uuid}/view");

        $this->assertEqualsWithDelta(1.55, $view->json('data.quantity'), 0.0001);
    }

    public function test_cannot_create_request_item_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/request-items/create', []);

        $response->assertStatus(403);
    }
}
