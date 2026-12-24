<?php

namespace App\Modules\Custom\Work\TaskNotes;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TaskNotesModel> */
class TaskNotesFactory extends Factory
{
    protected $model = TaskNotesModel::class;

    public function definition(): array
    {
        return [
            'title' => $this->faker->unique()->words(3, true),
            'body' => $this->faker->sentence(),
            'task_id' => TasksModel::factory(),
            'created_by_id' => UsersModel::SYSTEM,
        ];
    }
}
