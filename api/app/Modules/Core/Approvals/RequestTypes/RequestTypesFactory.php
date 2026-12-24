<?php

namespace App\Modules\Core\Approvals\RequestTypes;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RequestTypesModel>
 */
class RequestTypesFactory extends Factory
{
    protected $model = RequestTypesModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'description' => fake()->paragraph(),
            'requires_approval' => false,
            'status_id' => StatusesModel::factory(),
            'created_by_id' => 1,
        ];
    }
}
