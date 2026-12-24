<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

class MenusEditServiceTest extends MenusTestCase
{
    public function test_can_edit_a_menu_entry(): void
    {
        $fixture = $this->createMenuFixture(['title' => 'Old Title']);

        $response = $this->putJson("/api/menus/{$fixture->uuid}/edit", [
            'title' => 'New Title',
            'url' => $fixture->url,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.title', 'New Title');

        $this->assertDatabaseHas('menus', ['id' => $fixture->id, 'title' => 'New Title']);
    }

    public function test_cannot_move_a_menu_entry_under_itself(): void
    {
        $fixture = $this->createMenuFixture();

        $response = $this->putJson("/api/menus/{$fixture->uuid}/edit", [
            'title' => $fixture->title,
            'parent_id' => $fixture->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('data.field', 'parent_id');
    }

    public function test_cannot_move_a_menu_entry_under_its_own_child(): void
    {
        $parent = $this->createMenuFixture(['title' => 'Parent']);
        $child = $this->createMenuFixture(['title' => 'Child', 'parent_id' => $parent->id]);

        $response = $this->putJson("/api/menus/{$parent->uuid}/edit", [
            'title' => $parent->title,
            'parent_id' => $child->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('data.field', 'parent_id');
    }

    public function test_cannot_edit_menu_without_permission(): void
    {
        $fixture = $this->createMenuFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/menus/{$fixture->uuid}/edit", ['title' => 'X']);

        $response->assertStatus(403);
    }
}
