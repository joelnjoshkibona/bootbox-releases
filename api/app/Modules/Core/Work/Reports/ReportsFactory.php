<?php

namespace App\Modules\Core\Work\Reports;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReportsModel>
 */
class ReportsFactory extends Factory
{
    protected $model = ReportsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'type' => Str::limit(fake()->words(2, true), 30, ''),
            'params' => [],
            'status' => 'pending',
            'media_id' => null,
            'error_message' => fake()->paragraph(),
            'requested_by_id' => UsersModel::factory(),
            'created_by_id' => 1,
        ];
    }
}
