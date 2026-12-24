<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

class MenusReorderServiceTest extends MenusTestCase
{
    public function test_can_reorder_siblings(): void
    {
        $a = $this->createMenuFixture(['title' => 'A', 'position' => 0]);
        $b = $this->createMenuFixture(['title' => 'B', 'position' => 1]);

        $response = $this->postJson('/api/menus/reorder', [
            'entries' => [
                ['id' => $a->id, 'parent_id' => null, 'position' => 1],
                ['id' => $b->id, 'parent_id' => null, 'position' => 0],
            ],
        ]);

        $response->assertStatus(200)->assertJsonPath('data.updated', 2);
        $this->assertDatabaseHas('menus', ['id' => $a->id, 'position' => 1]);
        $this->assertDatabaseHas('menus', ['id' => $b->id, 'position' => 0]);
    }

    public function test_can_move_an_entry_to_a_different_parent(): void
    {
        $sectionOne = $this->createMenuFixture(['title' => 'One']);
        $sectionTwo = $this->createMenuFixture(['title' => 'Two']);
        $item = $this->createMenuFixture(['title' => 'Item', 'parent_id' => $sectionOne->id]);

        $response = $this->postJson('/api/menus/reorder', [
            'entries' => [
                ['id' => $item->id, 'parent_id' => $sectionTwo->id, 'position' => 0],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('menus', ['id' => $item->id, 'parent_id' => $sectionTwo->id]);
    }

    public function test_rejects_a_move_that_would_create_a_cycle(): void
    {
        $parent = $this->createMenuFixture(['title' => 'Parent']);
        $child = $this->createMenuFixture(['title' => 'Child', 'parent_id' => $parent->id]);

        $response = $this->postJson('/api/menus/reorder', [
            'entries' => [
                ['id' => $parent->id, 'parent_id' => $child->id, 'position' => 0],
            ],
        ]);

        $response->assertStatus(422)->assertJsonPath('data.code', 'CYCLE');
    }

    public function test_cannot_reorder_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/menus/reorder', ['entries' => []]);

        $response->assertStatus(403);
    }
}
