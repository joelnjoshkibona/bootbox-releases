<?php

namespace App\Modules\Kernel\Content\Menus;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MenusModel>
 */
class MenusFactory extends Factory
{
    protected $model = MenusModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'parent_id' => null,
            'title' => 'Test Menu '.uniqid(),
            'url' => '/test-menu-'.uniqid(),
            'icon' => 'File',
            'permission' => null,
            'module_route' => null,
            'position' => 0,
            'is_active' => true,
            'created_by_id' => 1,
        ];
    }
}
