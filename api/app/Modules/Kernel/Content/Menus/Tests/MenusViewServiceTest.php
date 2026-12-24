<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

class MenusViewServiceTest extends MenusTestCase
{
    public function test_can_view_a_menu_entry(): void
    {
        $fixture = $this->createMenuFixture(['title' => 'View Me']);

        $response = $this->getJson("/api/menus/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.title', 'View Me')
            ->assertJsonPath('data.uuid', $fixture->uuid);
    }

    public function test_cannot_view_menu_without_permission(): void
    {
        $fixture = $this->createMenuFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/menus/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
