<?php

namespace App\Modules\Custom\Work\Tasks;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TasksModel> */
class TasksFactory extends Factory
{
    protected $model = TasksModel::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(3, true),
            'description' => $this->faker->sentence(),
            'due_date' => $this->faker->dateTimeBetween('now', '+30 days')->format('Y-m-d'),
            'location_id' => CurrentOrganization::instance()->id(), // the organization's root location
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }
}
