<?php

namespace App\Modules\Core\Approvals\RequestItems;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RequestItemsModel>
 */
class RequestItemsFactory extends Factory
{
    protected $model = RequestItemsModel::class;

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
            'item_id' => null,
            'description' => Str::limit(fake()->words(2, true), 255, ''),
            'quantity' => fake()->randomFloat(2, 1, 1000),
            'amount' => fake()->randomFloat(2, 1, 1000),
            'created_by_id' => 1,
        ];
    }
}
