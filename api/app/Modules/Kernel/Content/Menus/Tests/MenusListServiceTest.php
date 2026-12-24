<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

class MenusListServiceTest extends MenusTestCase
{
    public function test_list_returns_a_nested_tree_ordered_by_position(): void
    {
        $section = $this->createMenuFixture(['title' => 'Section', 'position' => 0]);
        $this->createMenuFixture(['title' => 'Second Child', 'parent_id' => $section->id, 'position' => 1]);
        $this->createMenuFixture(['title' => 'First Child', 'parent_id' => $section->id, 'position' => 0]);

        $response = $this->getJson('/api/menus/list');

        $response->assertStatus(200);
        $tree = $response->json('data');

        $section = collect($tree)->firstWhere('title', 'Section');
        $this->assertNotNull($section);
        $this->assertCount(2, $section['children']);
        $this->assertSame('First Child', $section['children'][0]['title']);
        $this->assertSame('Second Child', $section['children'][1]['title']);
    }

    public function test_list_does_not_require_a_menus_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/menus/list');

        $response->assertStatus(200);
    }
}
