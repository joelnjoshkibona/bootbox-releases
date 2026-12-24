<?php

namespace App\Modules\Core\Places\Wards;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WardsModel>
 */
class WardsFactory extends Factory
{
    protected $model = WardsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'name' => Str::limit(fake()->words(2, true), 255, ''),
            'code' => Str::limit(fake()->words(2, true), 255, ''),
            'district' => Str::limit(fake()->words(2, true), 255, ''),
            'district_id' => 1,
            'district_code' => Str::limit(fake()->words(2, true), 255, ''),
            'region_id' => 1,
            'region_code' => Str::limit(fake()->words(2, true), 255, ''),
            'region' => Str::limit(fake()->words(2, true), 255, ''),
            'created_by_id' => 1,
        ];
    }
}
