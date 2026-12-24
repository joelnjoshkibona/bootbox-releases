<?php

namespace App\Modules\Core\Approvals\Requests;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RequestsModel>
 */
class RequestsFactory extends Factory
{
    protected $model = RequestsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'number' => 'Test Number '.uniqid(),
            'request_type_id' => RequestTypesModel::factory(),
            'requester_id' => UsersModel::factory(),
            'location_id' => null,
            'subject_type' => Str::limit(fake()->words(2, true), 255, ''),
            'subject_id' => null,
            'amount' => fake()->randomFloat(2, 1, 1000),
            'reason' => fake()->paragraph(),
            'status' => RequestsModel::STATUS_DRAFT,
            'current_step' => fake()->numberBetween(1, 1000),
            'created_by_id' => 1,
        ];
    }
}
