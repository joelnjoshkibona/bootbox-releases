<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use Illuminate\Support\Str;

class NotificationsRouteLockdownTest extends NotificationsTestCase
{
    public function test_create_and_edit_endpoints_are_not_registered(): void
    {
        // Routes/api.php deliberately omits create/edit — notifications are
        // produced only by NotificationDispatchService, and editing a
        // delivered notification would tamper with an audit trail. This
        // locks that design decision in place so a future regeneration
        // doesn't silently re-expose a manual-create path.
        $this->postJson('/api/notifications/create', [])->assertStatus(404);
        $this->putJson('/api/notifications/'.(string) Str::uuid().'/edit', [])->assertStatus(404);
    }
}
