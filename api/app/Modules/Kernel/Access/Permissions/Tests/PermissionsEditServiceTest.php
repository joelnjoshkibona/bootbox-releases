<?php

namespace App\Modules\Kernel\Access\Permissions\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class PermissionsEditServiceTest extends PermissionsTestCase
{
    public function test_can_edit_permission(): void
    {
        $fixture = $this->createPermissionFixture();

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'title' => 'Updated Title '.uniqid(),
            'module' => 'Updated Module '.uniqid(),
            'description' => 'Updated Description '.uniqid(),
        ];

        $response = $this->putJson("/api/permissions/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.title', $payload['title'])
            ->assertJsonPath('data.module', $payload['module'])
            ->assertJsonPath('data.description', $payload['description'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('permissions', [
            'uuid' => $fixture->uuid,
            'name' => $payload['name'],
            'title' => $payload['title'],
            'module' => $payload['module'],
            'description' => $payload['description'],
        ]);
    }

    public function test_cannot_edit_permission_without_permission(): void
    {
        $fixture = $this->createPermissionFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/permissions/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }

    public function test_edit_permission_keeps_own_name_valid(): void
    {
        // The unique rule ignores the record's own id
        // (unique:permissions,name,{$model->id}), so re-submitting the same
        // name on the same record must not be rejected as a duplicate.
        $fixture = $this->createPermissionFixture(['name' => 'Reports.export']);

        $response = $this->putJson("/api/permissions/{$fixture->uuid}/edit", [
            'name' => 'Reports.export',
            'title' => $fixture->title,
            'module' => $fixture->module,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Reports.export');
    }

    public function test_edit_permission_rejects_duplicate_name(): void
    {
        // Placeholder names deliberately NOT shaped like a real module's
        // auto-registered CRUD permissions (Module.list/.view/.create/.edit/
        // .delete/.bulkAction) -- 'Reports.view'/'Reports.delete' used to be
        // safe placeholders until a real Reports module was built this
        // session and auto-registered those exact names, colliding with
        // this fixture's insert. Any future real module could collide the
        // same way; these names are chosen to never look like a real one.
        $taken = $this->createPermissionFixture(['name' => 'ZzTestPlaceholder.alpha']);
        $target = $this->createPermissionFixture(['name' => 'ZzTestPlaceholder.beta']);

        $response = $this->putJson("/api/permissions/{$target->uuid}/edit", [
            'name' => 'ZzTestPlaceholder.alpha',
            'title' => $target->title,
            'module' => $target->module,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $this->assertDatabaseHas('permissions', [
            'uuid' => $target->uuid,
            'name' => 'ZzTestPlaceholder.beta',
        ]);
    }
}
