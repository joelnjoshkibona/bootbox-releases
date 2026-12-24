<?php

namespace App\Modules\Kernel\Content\Statuses\Tests;

class StatusesCreateServiceTest extends StatusesTestCase
{
    /**
     * Deliberate: create is not exposed for this module (see Routes/api.php's
     * top-of-file design comment) — a UI-created status would never be
     * referenced by any code, since the app's ACTIVE/PENDING/INACTIVE
     * constants are hardcoded to the three seeded rows. Assert the route
     * genuinely doesn't exist rather than asserting a specific status code,
     * since an unmatched route and an authorization failure look different.
     *
     * This is a regression test: if a future --force regenerate ever
     * silently re-adds this route (module.json's features.backend.create is
     * still declared true), this test fails and catches it.
     */
    public function test_create_endpoint_is_not_routed(): void
    {
        $response = $this->postJson('/api/statuses/create', [
            'name' => 'Should Not Be Creatable',
            'color' => '#ffffff',
        ]);

        $response->assertStatus(404);
    }
}
