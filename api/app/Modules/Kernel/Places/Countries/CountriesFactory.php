<?php

namespace App\Modules\Kernel\Places\Countries;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CountriesModel>
 */
class CountriesFactory extends Factory
{
    protected $model = CountriesModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'iso' => 'Test Iso '.uniqid(),
            'name' => 'Test Name '.uniqid(),
            'nicename' => Str::limit(fake()->words(2, true), 255, ''),
            'iso3' => Str::limit(fake()->words(2, true), 255, ''),
            'numcode' => Str::limit(fake()->words(2, true), 255, ''),
            'phonecode' => Str::limit(fake()->words(2, true), 255, ''),
            'created_by_id' => 1,
        ];
    }
}
