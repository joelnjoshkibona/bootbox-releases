<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RequestTypeStepsModel>
 */
class RequestTypeStepsFactory extends Factory
{
    protected $model = RequestTypeStepsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'request_type_id' => RequestTypesModel::factory(),
            'step_no' => fake()->numberBetween(1, 1000),
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [UsersModel::factory()->create()->id],
            'approver_combinator' => RequestTypeStepsModel::COMBINATOR_OR,
            'required_approvals' => fake()->numberBetween(1, 1000),
            'created_by_id' => 1,
        ];
    }
}
