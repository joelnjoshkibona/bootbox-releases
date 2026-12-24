<?php

namespace App\Modules\Kernel\Places\LocationTypes;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LocationTypesModel>
 */
class LocationTypesFactory extends Factory
{
    protected $model = LocationTypesModel::class;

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
            'color' => Str::limit(fake()->words(2, true), 255, ''),
            'created_by_id' => 1,
        ];
    }
}
