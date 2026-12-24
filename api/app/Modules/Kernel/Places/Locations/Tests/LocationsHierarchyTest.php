<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Places\LocationClosures\LocationClosuresModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Seeders\LocationsSeeder;

/**
 * Coverage for the hierarchy mechanism (circular-reference prevention +
 * location_closures rebuild correctness) and the delete-guard relationships
 * — none of which the auto-generated CRUD tests exercise, since they only
 * ever create/edit a single, unparented location.
 */
class LocationsHierarchyTest extends LocationsTestCase
{
    public function test_cannot_set_a_location_as_its_own_parent(): void
    {
        $location = $this->createLocationFixture();

        $response = $this->putJson("/api/locations/{$location->uuid}/edit", [
            'name' => $location->name,
            'code' => $location->code,
            'location_type_id' => $location->location_type_id,
            'parent_id' => $location->id,
            'status_id' => $location->status_id,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['parent_id']);
        $this->assertDatabaseHas('locations', ['id' => $location->id, 'parent_id' => $this->organizationId()]);
    }

    public function test_cannot_set_a_descendant_as_parent(): void
    {
        $grandparent = $this->createLocationFixture();
        $parent = $this->createLocationFixture(['parent_id' => $grandparent->id]);
        $child = $this->createLocationFixture(['parent_id' => $parent->id]);

        // Attempt to make $grandparent a child of its own grandchild — a cycle.
        $response = $this->putJson("/api/locations/{$grandparent->uuid}/edit", [
            'name' => $grandparent->name,
            'code' => $grandparent->code,
            'location_type_id' => $grandparent->location_type_id,
            'parent_id' => $child->id,
            'status_id' => $grandparent->status_id,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['parent_id']);
        $this->assertDatabaseHas('locations', ['id' => $grandparent->id, 'parent_id' => $this->organizationId()]);
    }

    public function test_reparenting_a_subtree_rebuilds_closures_for_the_whole_subtree(): void
    {
        // oldRoot -> parent -> child (3 generations)
        $oldRoot = $this->createLocationFixture();
        $parent = $this->createLocationFixture(['parent_id' => $oldRoot->id]);
        $child = $this->createLocationFixture(['parent_id' => $parent->id]);
        $newRoot = $this->createLocationFixture();

        // Reparent the middle node ($parent, carrying $child with it) under $newRoot.
        $response = $this->putJson("/api/locations/{$parent->uuid}/edit", [
            'name' => $parent->name,
            'code' => $parent->code,
            'location_type_id' => $parent->location_type_id,
            'parent_id' => $newRoot->id,
            'status_id' => $parent->status_id,
        ]);
        $response->assertStatus(200);

        // $oldRoot no longer has $parent or $child as descendants.
        $this->assertFalse(
            LocationClosuresModel::where('ancestor_id', $oldRoot->id)->where('descendant_id', $parent->id)->exists()
        );
        $this->assertFalse(
            LocationClosuresModel::where('ancestor_id', $oldRoot->id)->where('descendant_id', $child->id)->exists()
        );

        // $newRoot -> $parent is depth 1, $newRoot -> $child is depth 2 (still
        // carrying its own child, one level further down).
        $this->assertDatabaseHas('location_closures', [
            'ancestor_id' => $newRoot->id, 'descendant_id' => $parent->id, 'depth' => 1,
        ]);
        $this->assertDatabaseHas('location_closures', [
            'ancestor_id' => $newRoot->id, 'descendant_id' => $child->id, 'depth' => 2,
        ]);
        // $parent -> $child relationship itself is untouched by the reparent.
        $this->assertDatabaseHas('location_closures', [
            'ancestor_id' => $parent->id, 'descendant_id' => $child->id, 'depth' => 1,
        ]);
    }

    public function test_deleting_a_location_removes_its_closure_rows(): void
    {
        $parent = $this->createLocationFixture();
        $child = $this->createLocationFixture(['parent_id' => $parent->id]);

        $this->deleteJson("/api/locations/{$child->uuid}/delete")->assertStatus(200);

        $this->assertFalse(
            LocationClosuresModel::where('descendant_id', $child->id)->exists()
        );
    }

    public function test_delete_check_blocks_on_notifications_referencing_the_location(): void
    {
        $location = $this->createLocationFixture();
        NotificationsModel::factory()->create(['location_id' => $location->id]);

        $response = $this->getJson("/api/locations/{$location->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
        $this->assertContains(
            'notifications',
            array_column($response->json('data.relationships'), 'name')
        );
    }

    public function test_delete_check_blocks_on_notification_subscriptions_referencing_the_location(): void
    {
        $location = $this->createLocationFixture();
        NotificationSubscriptionsModel::factory()->create(['location_id' => $location->id]);

        $response = $this->getJson("/api/locations/{$location->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
        $this->assertContains(
            'notification_subscriptions',
            array_column($response->json('data.relationships'), 'name')
        );
    }

    public function test_delete_is_blocked_when_notifications_reference_the_location(): void
    {
        $location = $this->createLocationFixture();
        NotificationsModel::factory()->create(['location_id' => $location->id]);

        $response = $this->deleteJson("/api/locations/{$location->uuid}/delete");

        $response->assertStatus(422);
        $this->assertDatabaseHas('locations', ['id' => $location->id, 'deleted_at' => null]);
    }

    public function test_seeder_rebuild_all_closures_repairs_a_tree_seeded_without_events(): void
    {
        // Mirrors LocationsSeeder::seedData()'s LocationsModel::withoutEvents() bulk-insert
        // path (found live, 2026-08-23): suppressing created() to avoid firing every other
        // listener during bulk seeding also suppresses rebuildClosures(), leaving
        // location_closures with zero rows for the whole seeded tree.
        [$root, $child, $grandchild] = LocationsModel::withoutEvents(function () {
            $root = $this->createLocationFixture();
            $child = $this->createLocationFixture(['parent_id' => $root->id]);
            $grandchild = $this->createLocationFixture(['parent_id' => $child->id]);

            return [$root, $child, $grandchild];
        });

        // Confirm the bug actually reproduces here: zero closure rows for any of the three,
        // including each location's own self-closure.
        $this->assertSame(0, LocationClosuresModel::whereIn(
            'descendant_id',
            [$root->id, $child->id, $grandchild->id]
        )->count());

        (new LocationsSeeder)->rebuildAllClosures();

        foreach ([$root, $child, $grandchild] as $location) {
            $this->assertDatabaseHas('location_closures', [
                'ancestor_id' => $location->id, 'descendant_id' => $location->id, 'depth' => 0,
            ]);
        }
        $this->assertDatabaseHas('location_closures', [
            'ancestor_id' => $root->id, 'descendant_id' => $child->id, 'depth' => 1,
        ]);
        $this->assertDatabaseHas('location_closures', [
            'ancestor_id' => $root->id, 'descendant_id' => $grandchild->id, 'depth' => 2,
        ]);
        $this->assertDatabaseHas('location_closures', [
            'ancestor_id' => $child->id, 'descendant_id' => $grandchild->id, 'depth' => 1,
        ]);
    }
}
