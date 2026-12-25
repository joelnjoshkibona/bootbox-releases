<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;

class UsersActivityListServiceTest extends UsersTestCase
{
    public function test_can_view_user_activity_history(): void
    {
        $fixture = $this->createUserFixture();

        $response = $this->getJson("/api/users/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }

    /** A user's History (the web's user page and the phone's) names what changed as the user form does, in the reader's language. */
    public function test_history_names_a_users_changed_fields_in_the_readers_language(): void
    {
        $user = $this->createUserFixture();

        $this->putJson("/api/users/{$user->uuid}/edit", ['name' => $user->name, 'username' => 'omari.k', 'status_id' => StatusesModel::factory()->create()->id])->assertOk();

        $labels = fn (string $language) => collect($this->getJson("/api/users/{$user->uuid}/activity", ['Accept-Language' => $language])->assertOk()->json('data'))
            ->firstWhere('action', 'update')['changed_fields_labels'];
        $this->assertEqualsCanonicalizing(['Username', 'Status'], $labels('en'));
        $this->assertEqualsCanonicalizing(['Jina la mtumiaji', 'Hali'], $labels('sw'));
    }
}
