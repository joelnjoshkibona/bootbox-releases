<?php

namespace App\Modules\Core\Approvals\RequestApprovals;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RequestApprovalsModel>
 */
class RequestApprovalsFactory extends Factory
{
    protected $model = RequestApprovalsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'request_id' => RequestsModel::factory(),
            'step_no' => fake()->numberBetween(1, 1000),
            'approver_user_id' => UsersModel::factory(),
            'acted_by_user_id' => null,
            'approval_delegation_id' => null,
            'decision' => RequestApprovalsModel::DECISION_PENDING,
            'comment' => fake()->paragraph(),
            'acted_at' => now(),
            'created_by_id' => 1,
        ];
    }
}
