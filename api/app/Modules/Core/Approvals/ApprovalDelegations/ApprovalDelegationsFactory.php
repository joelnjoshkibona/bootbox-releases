<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApprovalDelegationsModel>
 */
class ApprovalDelegationsFactory extends Factory
{
    protected $model = ApprovalDelegationsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'delegator_user_id' => UsersModel::factory(),
            'delegate_user_id' => UsersModel::factory(),
            'valid_from' => now()->toDateString(),
            'valid_to' => now()->toDateString(),
            'reason' => fake()->paragraph(),
            'status' => ApprovalDelegationsModel::STATUS_ACTIVE,
            'created_by_id' => 1,
        ];
    }
}
