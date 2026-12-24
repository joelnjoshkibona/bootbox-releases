<?php

namespace App\Modules\Kernel\Content\Statuses\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class StatusesEditServiceTest extends StatusesTestCase
{
    public function test_can_edit_status(): void
    {
        $fixture = $this->createStatusFixture();

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'color' => '#123ABC',
            'description' => 'Updated Description '.uniqid(),
        ];

        $response = $this->putJson("/api/statuses/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.color', $payload['color'])
            ->assertJsonPath('data.description', $payload['description'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('statuses', [
            'uuid' => $fixture->uuid,
            'name' => $payload['name'],
            'color' => $payload['color'],
            'description' => $payload['description'],
        ]);
    }

    public function test_editing_status_with_duplicate_name_is_rejected(): void
    {
        $existing = $this->createStatusFixture(['name' => 'Existing Name '.uniqid()]);
        $fixture = $this->createStatusFixture();

        $response = $this->putJson("/api/statuses/{$fixture->uuid}/edit", [
            'name' => $existing->name,
            'color' => '#123ABC',
        ]);

        $response->assertStatus(422);

        $this->assertDatabaseHas('statuses', [
            'uuid' => $fixture->uuid,
            'name' => $fixture->name,
        ]);
        $this->assertDatabaseHas('statuses', [
            'uuid' => $existing->uuid,
            'name' => $existing->name,
        ]);
    }

    public function test_cannot_edit_status_without_permission(): void
    {
        $fixture = $this->createStatusFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/statuses/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
