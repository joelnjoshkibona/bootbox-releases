<?php

namespace App\Modules\Custom\Work\Products;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductsModel> */
class ProductsFactory extends Factory
{
    protected $model = ProductsModel::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(3, true),
            'sku' => $this->faker->words(3, true),
            'price' => $this->faker->randomFloat(2, 1, 1000),
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }
}
