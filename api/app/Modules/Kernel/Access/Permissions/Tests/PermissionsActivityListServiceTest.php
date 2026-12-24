<?php

namespace App\Modules\Kernel\Access\Permissions\Tests;

class PermissionsActivityListServiceTest extends PermissionsTestCase
{
    public function test_activity_history_records_create_and_update(): void
    {
        // Creating via the model directly (not withoutEvents) fires the
        // "created" activity hook, and the PUT below fires "updated" —
        // QUEUE_CONNECTION=sync in .env.testing means both SaveActivityLog
        // jobs run inline, so both entries are visible immediately.
        $fixture = $this->createPermissionFixture(['name' => 'Reports.archive']);

        $this->putJson("/api/permissions/{$fixture->uuid}/edit", [
            'name' => 'Reports.archive',
            'title' => 'Archive Reports (Updated)',
            'module' => $fixture->module,
        ])->assertStatus(200);

        $response = $this->getJson("/api/permissions/{$fixture->uuid}/activity");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $actions = collect($response->json('data'))->pluck('action');
        $this->assertTrue($actions->contains('create'));
        $this->assertTrue($actions->contains('update'));
    }
}
