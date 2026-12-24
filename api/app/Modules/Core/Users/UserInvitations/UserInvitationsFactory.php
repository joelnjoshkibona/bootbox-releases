<?php

namespace App\Modules\Core\Users\UserInvitations;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserInvitationsModel>
 */
class UserInvitationsFactory extends Factory
{
    protected $model = UserInvitationsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // user_invitations.id is a uuid primary key with a DB-level
            // default expression (see the create_user_invitations_table
            // migration). Eloquent's create() does not read it back without
            // an explicit refresh() because $incrementing is false, so we
            // set it here — mirrors UsersFactory/LocationTypesFactory.
            'id' => (string) Str::uuid(),
            'user_id' => UsersModel::factory(),
            // Tests that need to drive the /api/invitations/* endpoints
            // must know the raw token, so they should override this with
            // hash('sha256', $rawToken) and keep $rawToken for the request
            // payload. The random default here only matters for fixtures
            // that are never looked up by token (e.g. list/count assertions).
            'token_hash' => hash('sha256', Str::random(64)),
            'ticket_hash' => null,
            'ticket_expires_at' => null,
            'consumed_at' => null,
            'expires_at' => now()->addDays(7),
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }

    /**
     * Mark the invitation as already expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subDay(),
        ]);
    }

    /**
     * Mark the invitation as already consumed.
     */
    public function consumed(): static
    {
        return $this->state(fn (array $attributes) => [
            'consumed_at' => now(),
        ]);
    }
}
