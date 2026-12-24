<?php

namespace App\Modules\Core\Phone\PhoneReleases;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PhoneReleasesModel>
 */
class PhoneReleasesFactory extends Factory
{
    protected $model = PhoneReleasesModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'version' => 'Test Version '.uniqid(),
            'version_code' => fake()->unique()->numberBetween(100000, 999999),
            'apk_media_id' => 1,
            'ota_media_id' => null,
            'is_active' => false,
            'is_mandatory' => false,
            'created_by_id' => 1,
        ];
    }
}
