<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

abstract class MenusTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createMenuFixture(array $overrides = []): MenusModel
    {
        return MenusModel::create(array_merge([
            'title' => 'Test Menu '.uniqid(),
            'url' => '/test-menu-'.uniqid(),
            'icon' => 'File',
            'parent_id' => null,
            'permission' => null,
            'position' => 0,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
