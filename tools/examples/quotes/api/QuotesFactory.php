<?php

namespace App\Modules\Custom\Work\Quotes;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuotesModel> */
class QuotesFactory extends Factory
{
    protected $model = QuotesModel::class;

    public function definition(): array
    {
        return [
            'customer' => $this->faker->unique()->words(3, true),
            'valid_until' => $this->faker->dateTimeBetween('now', '+30 days')->format('Y-m-d'),
            'notes' => $this->faker->sentence(),
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }
}
