<?php

namespace App\Modules\Kernel\Access\Permissions\Tests;

class PermissionsListServiceTest extends PermissionsTestCase
{
    public function test_can_list_permissions(): void
    {
        $f1 = $this->createPermissionFixture();
        $f2 = $this->createPermissionFixture();
        $f3 = $this->createPermissionFixture();

        $response = $this->getJson('/api/permissions/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_can_list_permissions_filtered_by_name(): void
    {
        // The seeders already populate the permissions table with
        // "{Module}.{action}" rows for every module (Helpers::
        // saveModuleCRUDPermissions runs per-module), so exercise the
        // module's own filter support (filterableFields includes "name")
        // against a real seeded row rather than only a factory fixture.
        $response = $this->getJson('/api/permissions/list?'.http_build_query([
            'filters' => [
                'name' => ['operator' => 'eq', 'value' => 'Permissions.list'],
            ],
        ]));

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $names = collect($response->json('data.data'))->pluck('name');
        $this->assertEquals(['Permissions.list'], $names->all());
    }

    public function test_cannot_list_permissions_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/permissions/list');

        $response->assertStatus(403);
    }
}
