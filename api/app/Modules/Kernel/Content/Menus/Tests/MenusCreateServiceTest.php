<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

class MenusCreateServiceTest extends MenusTestCase
{
    public function test_can_create_a_top_level_menu_entry(): void
    {
        $payload = [
            'title' => 'Test Menu '.uniqid(),
            'url' => '/test',
            'icon' => 'File',
            'permission' => 'Users.list',
        ];

        $response = $this->postJson('/api/menus/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.title', $payload['title'])
            ->assertJsonPath('data.url', $payload['url'])
            ->assertJsonPath('data.parent_id', null);

        // Not asserting an exact position: the seeded baseline tree (Main,
        // etc. -- see MenusSeederData.json) already occupies top-level
        // positions, so a freshly created top-level entry is auto-assigned
        // whatever comes after them, not necessarily 0.
        $this->assertIsInt($response->json('data.position'));
        $this->assertDatabaseHas('menus', ['title' => $payload['title']]);
    }

    public function test_can_create_a_child_menu_entry_under_a_parent(): void
    {
        $parent = $this->createMenuFixture(['title' => 'Section']);

        $sibling = $this->createMenuFixture(['title' => 'Sibling', 'parent_id' => $parent->id, 'position' => 0]);

        $response = $this->postJson('/api/menus/create', [
            'title' => 'Child',
            'parent_id' => $parent->id,
            'permission' => 'Users.list',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.parent_id', $parent->id)
            // Auto-positioned to the end of its siblings (sibling is at 0).
            ->assertJsonPath('data.position', 1);
    }

    public function test_a_page_needs_exactly_one_existing_permission(): void
    {
        $this->postJson('/api/menus/create', ['title' => 'Guarded', 'permission' => ['Users.list', 'Logs.list']])
            ->assertStatus(422)->assertJsonValidationErrors(['permission']);
        $this->postJson('/api/menus/create', ['title' => 'Guarded', 'permission' => 'Foo.list'])
            ->assertStatus(422)->assertJsonValidationErrors(['permission']);
        $this->postJson('/api/menus/create', ['title' => 'Guarded'])
            ->assertStatus(422)->assertJsonValidationErrors(['permission']);

        $this->postJson('/api/menus/create', ['title' => 'Guarded', 'permission' => ['Users.list']])
            ->assertStatus(201)->assertJsonPath('data.permission', 'Users.list');
    }

    public function test_cannot_create_menu_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/menus/create', []);

        $response->assertStatus(403);
    }
}
