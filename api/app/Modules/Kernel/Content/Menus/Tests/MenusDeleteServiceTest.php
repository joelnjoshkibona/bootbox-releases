<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

class MenusDeleteServiceTest extends MenusTestCase
{
    public function test_can_delete_a_menu_entry(): void
    {
        $fixture = $this->createMenuFixture();

        $response = $this->deleteJson("/api/menus/{$fixture->uuid}/delete");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertSoftDeleted('menus', ['id' => $fixture->id]);
    }

    public function test_deleting_a_section_also_deletes_its_children(): void
    {
        $parent = $this->createMenuFixture(['title' => 'Section']);
        $child = $this->createMenuFixture(['title' => 'Child', 'parent_id' => $parent->id]);

        $response = $this->deleteJson("/api/menus/{$parent->uuid}/delete");

        $response->assertStatus(200);
        $this->assertSoftDeleted('menus', ['id' => $parent->id]);
        $this->assertSoftDeleted('menus', ['id' => $child->id]);
    }

    public function test_cannot_delete_menu_without_permission(): void
    {
        $fixture = $this->createMenuFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/menus/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
