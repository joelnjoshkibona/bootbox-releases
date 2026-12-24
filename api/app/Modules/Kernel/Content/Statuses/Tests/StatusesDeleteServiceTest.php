<?php

namespace App\Modules\Kernel\Content\Statuses\Tests;

class StatusesDeleteServiceTest extends StatusesTestCase
{
    /**
     * Deliberate: delete is not exposed for this module (see Routes/api.php's
     * top-of-file design comment) — deleting a system status would collapse
     * auth and user lifecycle, since the app's ACTIVE/PENDING/INACTIVE
     * constants are hardcoded to the three seeded rows.
     *
     * This is a regression test: if a future --force regenerate ever
     * silently re-adds this route (module.json's features.backend.delete is
     * still declared true), this test fails and catches it.
     */
    public function test_delete_endpoint_is_not_routed(): void
    {
        $fixture = $this->createStatusFixture();

        $response = $this->deleteJson("/api/statuses/{$fixture->uuid}/delete");

        $response->assertStatus(404);

        $this->assertDatabaseHas('statuses', ['uuid' => $fixture->uuid]);
    }
}
