<?php

namespace App\Modules\Kernel\Users\Users;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UsersModel>
 */
class UsersFactory extends Factory
{
    protected $model = UsersModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The users.uuid column relies on a DB-level default expression
            // (see the create_users_table migration), which Eloquent's
            // create() does not read back without an explicit refresh().
            // Setting it here means factory-created models have a working
            // uuid immediately, matching how every consumer of this factory
            // uses it (e.g. building "/api/users/{uuid}/..." URLs in tests).
            'uuid' => (string) Str::uuid(),
            'name' => Str::limit(fake()->words(2, true), 255, ''),
            'username' => 'Test Username '.uniqid(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => 'Test Phone '.uniqid(),
            'password' => Str::limit(fake()->words(2, true), 255, ''),
            'password_set_at' => now(),
            'status_id' => StatusesModel::ACTIVE,
            'last_logged_in_at' => now(),
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }

    /** The known TOTP secret tests and local dev use. */
    public const TWO_FACTOR_SECRET = 'JBSWY3DPEHPK3PXP';

    /** @var list<string> */
    public const TWO_FACTOR_RECOVERY_CODES = ['abcd-ef01', '2345-6789'];

    /** A user with the TOTP second step confirmed, using TWO_FACTOR_SECRET and TWO_FACTOR_RECOVERY_CODES. */
    public function withTwoFactor(): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => self::TWO_FACTOR_SECRET,
            'two_factor_recovery_codes' => self::TWO_FACTOR_RECOVERY_CODES,
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
