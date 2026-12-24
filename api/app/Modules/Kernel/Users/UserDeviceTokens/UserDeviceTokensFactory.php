<?php

namespace App\Modules\Kernel\Users\UserDeviceTokens;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserDeviceTokensModel>
 */
class UserDeviceTokensFactory extends Factory
{
    protected $model = UserDeviceTokensModel::class;

    /**
     * Define the model's default state.
     *
     * Defaults to an active "web" push subscription, matching the shape
     * the register endpoint writes for platform=web requests.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The user_device_tokens.uuid column relies on a DB-level
            // default expression (see the create_user_device_tokens_table
            // migration), which Eloquent's create() does not read back
            // without an explicit refresh(). Setting it here means
            // factory-created models have a working uuid immediately.
            'uuid' => (string) Str::uuid(),
            'user_id' => UsersModel::DEVELOPER,
            'token' => null,
            'endpoint' => 'https://push.example.com/'.Str::uuid(),
            'p256dh' => Str::random(87),
            'auth_key' => Str::random(22),
            'platform' => 'web',
            'device_name' => fake()->words(2, true),
            'is_active' => true,
            'last_used_at' => now(),
            'created_by_id' => UsersModel::DEVELOPER,
        ];
    }

    /**
     * A native (Android/iOS) FCM token subscription instead of the
     * default web-push shape.
     */
    public function native(string $platform = 'android'): static
    {
        return $this->state(fn (array $attributes) => [
            'platform' => $platform,
            'endpoint' => null,
            'p256dh' => null,
            'auth_key' => null,
            'token' => Str::random(64),
        ]);
    }

    /**
     * A previously-removed (deactivated) subscription.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
